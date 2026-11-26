<?php
/**
 * Kostaryka Code - WebP copies of the media library (replaces Smush, 2.7.0).
 *
 * The site's Smush Pro has no WPMU DEV connection, so it never made WebP files, and the
 * FlyingPress build on the site has its image optimiser stubbed out. This module does the job
 * locally with Imagick (no external service):
 *
 * 1. Files: for every JPEG/PNG of an attachment (the main file and every generated size) a WebP
 *    copy is written to wp-content/smush-webp/<path inside uploads>.webp. The folder name is a
 *    leftover of Smush; the 2674 WebP files made on 2026-11-26 already live there.
 *    Quality 72 for photos (JPEG), 82 for PNG; metadata stripped. A WebP is kept only when it is
 *    at least 5 % smaller than the source; otherwise the source keeps being served.
 * 2. When: a new upload (or a regenerated image) is converted by a single WP-Cron event about
 *    30 s later, so the upload itself stays fast. A daily WP-Cron run fills in whatever is
 *    missing (time budget per run). Deleting an attachment deletes its WebP files.
 * 3. Serving: in the final HTML that FlyingPress caches (filter flying_press_optimization:after)
 *    URLs of uploads/*.jpg|jpeg|png become the WebP URL when a smaller WebP exists. <meta> tags
 *    (Open Graph images) and JSON-LD stay untouched.
 *
 * Switch off: define KDC_WEBP_DISABLE as true in wp-config.php.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Webp
{
    /** Folder inside wp-content (legacy Smush name, kept so existing files are reused). */
    const DIR_NAME = "smush-webp";

    /** Attachment meta: conversion done with this module version. */
    const META = "_kdc_webp_v";
    const META_VERSION = 1;

    const CRON_DAILY = "kdc_webp_daily";
    const CRON_SINGLE = "kdc_webp_convert_attachment";

    const QUALITY_JPEG = 72;
    const QUALITY_PNG = 82;

    /** Seconds the daily run may spend. */
    const DAILY_BUDGET = 25;

    /** @var array<string,string|false> URL lookups during one HTML rewrite */
    private static $lookup = [];

    public static function init()
    {
        if (defined("KDC_WEBP_DISABLE") && KDC_WEBP_DISABLE) {
            return;
        }

        add_filter("wp_generate_attachment_metadata", [__CLASS__, "on_metadata"], 99, 2);
        add_action(self::CRON_SINGLE, [__CLASS__, "convert_attachment"]);
        add_action(self::CRON_DAILY, [__CLASS__, "daily"]);
        add_action("init", [__CLASS__, "schedule"]);
        add_action("delete_attachment", [__CLASS__, "on_delete"]);
        add_filter("flying_press_optimization:after", [__CLASS__, "rewrite_html"], 30);
    }

    /* ------------------------------------------------------------------
     * Paths
     * ---------------------------------------------------------------- */

    public static function dir()
    {
        return WP_CONTENT_DIR . "/" . self::DIR_NAME;
    }

    /**
     * WebP path for a file inside uploads, or null for files outside uploads.
     *
     * @param string $src Absolute path of a file in uploads.
     * @return string|null
     */
    public static function dest_for($src)
    {
        $base = wp_upload_dir()["basedir"];
        if (strpos($src, $base . "/") !== 0) {
            return null;
        }
        return self::dir() . substr($src, strlen($base)) . ".webp";
    }

    /**
     * Main file and every generated size of an attachment.
     *
     * @param int $id
     * @return string[]
     */
    public static function files_for($id)
    {
        $file = get_attached_file($id);
        if (!$file) {
            return [];
        }
        $files = [$file];
        $meta = wp_get_attachment_metadata($id);
        $dir = dirname($file);
        if (is_array($meta) && !empty($meta["sizes"]) && is_array($meta["sizes"])) {
            foreach ($meta["sizes"] as $size) {
                if (!empty($size["file"])) {
                    $files[] = $dir . "/" . $size["file"];
                }
            }
        }
        return array_values(array_unique($files));
    }

    private static function is_webp($path)
    {
        return is_file($path) && @file_get_contents($path, false, null, 8, 4) === "WEBP";
    }

    /* ------------------------------------------------------------------
     * Conversion
     * ---------------------------------------------------------------- */

    /**
     * @param string $src Absolute path of a JPEG or PNG in uploads.
     * @return string "ok" (WebP present), "skip" (WebP not smaller, source stays), "error"
     */
    public static function convert_file($src)
    {
        if (!preg_match('/\.(jpe?g|png)$/i', $src) || !is_file($src)) {
            return "skip";
        }
        $dest = self::dest_for($src);
        if ($dest === null) {
            return "skip";
        }
        if (self::is_webp($dest) && filemtime($dest) >= filemtime($src)) {
            return "ok";
        }
        if (!class_exists("Imagick")) {
            return "error";
        }

        try {
            $is_png = (bool) preg_match('/\.png$/i', $src);
            $im = new Imagick($src);
            $im->setImageFormat("webp");
            $im->setOption("webp:method", "4");
            $im->setImageCompressionQuality($is_png ? self::QUALITY_PNG : self::QUALITY_JPEG);
            $im->stripImage();
            $blob = $im->getImagesBlob();
            $im->clear();
        } catch (Throwable $e) {
            return "error";
        }

        if (substr($blob, 8, 4) === "WEBP" && strlen($blob) < filesize($src) * 0.95) {
            wp_mkdir_p(dirname($dest));
            $tmp = $dest . ".kdctmp";
            if (file_put_contents($tmp, $blob) === false) {
                return "error";
            }
            rename($tmp, $dest);
            return "ok";
        }

        // Not worth it: remove a stale copy so the source keeps being served.
        if (is_file($dest)) {
            @unlink($dest);
        }
        return "skip";
    }

    /**
     * @param int $id Attachment ID.
     * @return array<string,int> counts per result
     */
    public static function convert_attachment($id)
    {
        $id = (int) $id;
        $mime = get_post_mime_type($id);
        $counts = ["ok" => 0, "skip" => 0, "error" => 0];
        if (!in_array($mime, ["image/jpeg", "image/png"], true)) {
            update_post_meta($id, self::META, self::META_VERSION);
            return $counts;
        }
        foreach (self::files_for($id) as $file) {
            $counts[self::convert_file($file)]++;
        }
        if ($counts["error"] === 0) {
            update_post_meta($id, self::META, self::META_VERSION);
        }
        return $counts;
    }

    /* ------------------------------------------------------------------
     * Hooks
     * ---------------------------------------------------------------- */

    public static function schedule()
    {
        if (!wp_next_scheduled(self::CRON_DAILY)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, "daily", self::CRON_DAILY);
        }
    }

    /**
     * New upload or regenerated sizes: convert shortly after, outside the upload request.
     */
    public static function on_metadata($metadata, $id)
    {
        if (wp_attachment_is_image($id)) {
            delete_post_meta($id, self::META);
            wp_schedule_single_event(time() + 30, self::CRON_SINGLE, [(int) $id]);
        }
        return $metadata;
    }

    public static function on_delete($id)
    {
        foreach (self::files_for($id) as $file) {
            $dest = self::dest_for($file);
            if ($dest && is_file($dest)) {
                @unlink($dest);
            }
        }
    }

    /**
     * Daily catch-up: attachments not yet handled by this module, within a time budget.
     *
     * @return array summary
     */
    public static function daily()
    {
        $start = microtime(true);
        $ids = get_posts([
            "post_type" => "attachment",
            "post_status" => "inherit",
            "post_mime_type" => ["image/jpeg", "image/png"],
            "fields" => "ids",
            "posts_per_page" => 300,
            "orderby" => "ID",
            "order" => "DESC",
            "meta_query" => [["key" => self::META, "compare" => "NOT EXISTS"]],
            "no_found_rows" => true,
        ]);
        $done = 0;
        foreach ($ids as $id) {
            if (microtime(true) - $start > self::DAILY_BUDGET) {
                break;
            }
            self::convert_attachment($id);
            $done++;
        }
        return ["checked" => $done, "waiting" => count($ids) - $done];
    }

    /* ------------------------------------------------------------------
     * Serving
     * ---------------------------------------------------------------- */

    /**
     * @param string $html Final page HTML (FlyingPress).
     * @return string
     */
    public static function rewrite_html($html)
    {
        if (!is_string($html) || $html === "") {
            return $html;
        }
        $original = $html;
        $uploads = wp_upload_dir();
        $baseurl = $uploads["baseurl"];
        $basedir = $uploads["basedir"];
        $webp_url = content_url(self::DIR_NAME);

        // Keep <meta> (Open Graph images) and JSON-LD as they are.
        $protected = [];
        $html = preg_replace_callback(
            '#<meta\b[^>]*>|<script\b[^>]*application/ld\+json[^>]*>.*?</script>#is',
            function ($m) use (&$protected) {
                $key = "%%KDCWEBP" . count($protected) . "%%";
                $protected[$key] = $m[0];
                return $key;
            },
            $html
        );
        if (!is_string($html)) {
            return $original;
        }

        $pattern = "#" . preg_quote($baseurl, "#") . "/([^\"'\\s\\)\\?,]+?\\.(?:jpe?g|png))(?=[\"'\\s\\),?])#i";
        $result = preg_replace_callback(
            $pattern,
            function ($m) use ($basedir, $webp_url) {
                $rel = $m[1];
                if (!array_key_exists($rel, self::$lookup)) {
                    $src = $basedir . "/" . $rel;
                    $dest = self::dir() . "/" . $rel . ".webp";
                    self::$lookup[$rel] =
                        is_file($src) && is_file($dest) && filesize($dest) < filesize($src)
                            ? $webp_url . "/" . $rel . ".webp"
                            : false;
                }
                return self::$lookup[$rel] !== false ? self::$lookup[$rel] : $m[0];
            },
            $html
        );
        if (!is_string($result)) {
            $result = $html;
        }

        return $protected ? strtr($result, $protected) : $result;
    }
}
