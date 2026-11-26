<?php
/**
 * Kostaryka Code - crop point ("Punkt kadrowania") per photo.
 *
 * The client sets a point on a photo (for example a face); tiles that crop the photo
 * (object-fit: cover) keep that point in view. The lightbox still opens the whole photo.
 *
 * Storage: attachment meta _kdc_focal_x and _kdc_focal_y, percent 0-100 (one decimal).
 * Missing meta = centre (50 / 50), which is the look without this feature.
 *
 * Admin UI: the same small control (dist/admin-focal.js) appears
 *  - in the media library and the media modal (attachment details),
 *  - in the side panel of an ACF gallery field (opened by clicking a photo).
 * The point is saved by AJAX the moment it is clicked.
 *
 * Front end: the CSS for the photos of the trip gallery and program day tiles (single trip), of the
 * home page cards and of the two photo blocks of "O nas" is printed in <head>. It matches the file name in img[src] / a[href] (Breakdance does not print attachment
 * ids), so it needs no JavaScript and causes no jump on load.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Focal
{
    const META_X = "_kdc_focal_x";
    const META_Y = "_kdc_focal_y";
    const NONCE = "kdc_focal";
    // ACF gallery field of the trip gallery (template 69, Gallery elements 110 and 194)
    const TRIP_GALLERY_FIELD_KEY = "field_698b550b3052d";
    // Program days: repeater trip_list, its photo gallery sub-field (global block 523, round 3 G2a)
    // and the former single photo sub-field
    const TRIP_DAYS_FIELD_KEY = "field_698b9e15f4f78";
    const TRIP_DAY_IMAGES_FIELD_KEY = "field_kdc_trip_images";
    const TRIP_DAY_IMAGE_FIELD_KEY = "field_698b9e81f4f7b";
    // Home page stackable cards: repeater "section", its photo gallery sub-field and the former photo
    const HOME_CARDS_FIELD_KEY = "field_694a7fd2160e7";
    const HOME_CARD_IMAGES_FIELD_KEY = "field_kdc_home_section_images";
    const HOME_CARD_IMAGE_FIELD_KEY = "field_694a807e160e9";
    // Page "O nas": photo galleries of the two info blocks and the former single photos
    const ABOUT_PAGE_ID = 643;
    const ABOUT_IMAGE_FIELD_KEYS = [
        "field_kdc_about_block_1_images",
        "field_kdc_about_block_2_images",
        "field_about_info_block_1_image",
        "field_about_info_block_2_image",
    ];

    public static function init()
    {
        add_filter("attachment_fields_to_edit", [__CLASS__, "media_field"], 10, 2);
        add_action("wp_ajax_kdc_focal_get", [__CLASS__, "ajax_get"]);
        add_action("wp_ajax_kdc_focal_set", [__CLASS__, "ajax_set"]);
        add_action("admin_enqueue_scripts", [__CLASS__, "enqueue_admin"]);
        add_action("wp_head", [__CLASS__, "print_trip_css"], 20);
    }

    /* ---------- storage ---------- */

    /** @return array{0: float, 1: float}|null  [x, y] in percent, or null when no point is set. */
    public static function get($attachment_id)
    {
        $x = get_post_meta($attachment_id, self::META_X, true);
        $y = get_post_meta($attachment_id, self::META_Y, true);
        if ($x === "" || $y === "" || !is_numeric($x) || !is_numeric($y)) {
            return null;
        }
        return [self::clamp((float) $x), self::clamp((float) $y)];
    }

    private static function clamp($value)
    {
        return round(max(0, min(100, $value)), 1);
    }

    /* ---------- admin: media library and modal ---------- */

    public static function media_field($form_fields, $post)
    {
        if (!wp_attachment_is_image($post)) {
            return $form_fields;
        }
        $form_fields["kdc_focal"] = [
            "label" => "Punkt kadrowania",
            "input" => "html",
            "html" => '<div class="kdc-focal" data-id="' . (int) $post->ID . '"></div>',
            "helps" => "Kliknij w zdjęciu miejsce, które ma zawsze być widoczne w kafelku (np. twarz).",
        ];
        return $form_fields;
    }

    public static function enqueue_admin($hook)
    {
        if (!in_array($hook, ["post.php", "post-new.php", "upload.php"], true)) {
            return;
        }
        $css = "dist/admin-focal.css";
        $js = "dist/admin-focal.js";
        $ver = function ($relative) {
            $file = KOSTARYKA_TRIP_MAP_PLUGIN_DIR . $relative;
            return file_exists($file)
                ? KOSTARYKA_TRIP_MAP_VERSION . "." . filemtime($file)
                : KOSTARYKA_TRIP_MAP_VERSION;
        };
        wp_enqueue_style("kdc-admin-focal", KOSTARYKA_TRIP_MAP_PLUGIN_URL . $css, [], $ver($css));
        wp_enqueue_script(
            "kdc-admin-focal",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . $js,
            [],
            $ver($js),
            ["in_footer" => true],
        );
        wp_localize_script("kdc-admin-focal", "kdcFocal", [
            "ajaxUrl" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce(self::NONCE),
        ]);
    }

    private static function ajax_guard()
    {
        check_ajax_referer(self::NONCE, "nonce");
        $id = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
        if (!$id || !wp_attachment_is_image($id) || !current_user_can("edit_post", $id)) {
            wp_send_json_error(["message" => "forbidden"], 403);
        }
        return $id;
    }

    public static function ajax_get()
    {
        $id = self::ajax_guard();
        $src = wp_get_attachment_image_src($id, "large");
        $point = self::get($id);
        wp_send_json_success([
            "url" => $src ? $src[0] : "",
            "width" => $src ? (int) $src[1] : 0,
            "height" => $src ? (int) $src[2] : 0,
            "x" => $point ? $point[0] : null,
            "y" => $point ? $point[1] : null,
        ]);
    }

    /** Sets the point; "reset" = 1 removes it (back to the centre). */
    public static function ajax_set()
    {
        $id = self::ajax_guard();
        if (!empty($_POST["reset"])) {
            delete_post_meta($id, self::META_X);
            delete_post_meta($id, self::META_Y);
            wp_send_json_success(["x" => null, "y" => null]);
        }
        if (!isset($_POST["x"], $_POST["y"]) || !is_numeric($_POST["x"]) || !is_numeric($_POST["y"])) {
            wp_send_json_error(["message" => "bad value"], 400);
        }
        $x = self::clamp((float) $_POST["x"]);
        $y = self::clamp((float) $_POST["y"]);
        update_post_meta($id, self::META_X, $x);
        update_post_meta($id, self::META_Y, $y);
        wp_send_json_success(["x" => $x, "y" => $y]);
    }

    /* ---------- front end: trip gallery ---------- */

    /**
     * Attachment ids of the photos that can carry a crop point on this request:
     *  - single trip: trip gallery and program day photos,
     *  - front page: photos of the stackable cards (global block 84),
     *  - page "O nas" (643): photos of the two info blocks.
     */
    private static function photo_ids_for_request()
    {
        $ids = [];

        if (is_singular("oferta")) {
            $gallery = get_field(self::TRIP_GALLERY_FIELD_KEY, get_the_ID(), false);
            $ids = is_array($gallery) ? $gallery : [];

            // photos of the program days (tile sliders)
            $days = get_field(self::TRIP_DAYS_FIELD_KEY, get_the_ID(), false);
            if (is_array($days)) {
                foreach ($days as $day) {
                    $day_images = $day[self::TRIP_DAY_IMAGES_FIELD_KEY] ?? [];
                    $ids = array_merge($ids, is_array($day_images) ? $day_images : []);
                    $ids[] = $day[self::TRIP_DAY_IMAGE_FIELD_KEY] ?? 0;
                }
            }
        } elseif (is_front_page()) {
            $cards = get_field(self::HOME_CARDS_FIELD_KEY, get_queried_object_id(), false);
            if (is_array($cards)) {
                foreach ($cards as $card) {
                    $card_images = $card[self::HOME_CARD_IMAGES_FIELD_KEY] ?? [];
                    $ids = array_merge($ids, is_array($card_images) ? $card_images : []);
                    $ids[] = $card[self::HOME_CARD_IMAGE_FIELD_KEY] ?? 0;
                }
            }
        } elseif (is_page(self::ABOUT_PAGE_ID)) {
            foreach (self::ABOUT_IMAGE_FIELD_KEYS as $key) {
                $value = get_field($key, self::ABOUT_PAGE_ID, false);
                $ids = array_merge($ids, is_array($value) ? $value : [$value]);
            }
        }

        return array_values(array_unique(array_filter(array_map("intval", $ids))));
    }

    /**
     * Tiles of the trip gallery: Breakdance Gallery items are
     * a.ee-gallery-item[href] > figure > img[src]. The file name of the original photo appears
     * in both (Smush may rewrite the folder and add ".webp", resized files add "-WxH").
     */
    public static function print_trip_css()
    {
        if (is_admin() || !function_exists("get_field")) {
            return;
        }
        $ids = self::photo_ids_for_request();
        if (!$ids) {
            return;
        }

        // base names (no extension) of every photo in the gallery, to detect name collisions
        $stems = [];
        foreach ($ids as $id) {
            $file = get_post_meta($id, "_wp_attached_file", true);
            if ($file) {
                $stems[$id] = pathinfo(basename($file), PATHINFO_FILENAME);
            }
        }

        $rules = "";
        foreach ($ids as $id) {
            $point = self::get($id);
            if (!$point || empty($stems[$id])) {
                continue;
            }
            // WordPress adds "-scaled" to the big original only; resized files are named without it
            $stem = preg_replace('/-scaled$/', '', $stems[$id]);

            // "stem-" also matches resized files (stem-768x1156.jpg); skip it when another photo of
            // the gallery has a name that starts with "stem-" but is not a size suffix
            $allow_sized = true;
            foreach ($stems as $other_id => $other) {
                if ($other_id !== $id && strpos($other, $stem . "-") === 0) {
                    $rest = substr($other, strlen($stem));
                    if (!preg_match('/^-(\d+x\d+|scaled)$/', $rest)) {
                        $allow_sized = false;
                    }
                }
            }

            $needle = str_replace(['"', "\\"], "", $stem);
            $selectors = [
                '.ee-gallery-item img[src*="/' . $needle . '."]',
                '.ee-gallery-item[href*="/' . $needle . '."] img',
            ];
            if ($allow_sized) {
                $selectors[] = '.ee-gallery-item img[src*="/' . $needle . '-"]';
                $selectors[] = '.ee-gallery-item[href*="/' . $needle . '-"] img';
            }
            $rules .=
                implode(",", $selectors) .
                "{object-position:" .
                $point[0] .
                "% " .
                $point[1] .
                "%}";
        }

        if ($rules !== "") {
            echo '<style id="kdc-focal">' . $rules . "</style>\n";
        }
    }
}
