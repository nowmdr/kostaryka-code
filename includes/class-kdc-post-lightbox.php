<?php
/**
 * Kostaryka Code - blog post photo lightbox.
 *
 * Loads dist/post-lightbox.js|css on single blog posts. Every Breakdance image with the class
 * "kdc-post-img" opens the full, uncropped photo on click, with the caption under the photo
 * (".kdc-post-caption"), arrows between the post's photos, Esc / arrow keys and swipe.
 * Not loaded in the Breakdance editor.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Post_Lightbox
{
    public static function init()
    {
        add_action("wp_enqueue_scripts", [__CLASS__, "enqueue"], 20);
    }

    private static function asset_version($relative_path)
    {
        $file = KOSTARYKA_TRIP_MAP_PLUGIN_DIR . $relative_path;

        return file_exists($file)
            ? KOSTARYKA_TRIP_MAP_VERSION . "." . filemtime($file)
            : KOSTARYKA_TRIP_MAP_VERSION;
    }

    public static function enqueue()
    {
        if (is_admin() || !is_singular("post")) {
            return;
        }
        if (isset($_GET["breakdance"]) || isset($_GET["breakdance_iframe"])) {
            return;
        }

        wp_enqueue_style(
            "kdc-post-lightbox",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . "dist/post-lightbox.css",
            [],
            self::asset_version("dist/post-lightbox.css"),
        );

        wp_enqueue_script(
            "kdc-post-lightbox",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . "dist/post-lightbox.js",
            [],
            self::asset_version("dist/post-lightbox.js"),
            ["in_footer" => true, "strategy" => "defer"],
        );
    }
}
