<?php
/**
 * Kostaryka Code - desktop mega menu "Nasza oferta" (Breakdance header, AdvancedTabs "custom-tabs").
 *
 * - ACF image fields on the options page "Ustawienia Globalne" (tab "Menu"): one photo per country.
 *   An empty field keeps the photo set in the Breakdance header (the toucan).
 *   One more field for the tab "Na wasz sposób" (link path /oferta/).
 * - dist/menu.js (every public page, the header is global):
 *   a click on a country tab opens that country's page (the link of the panel's "wszystkie" button),
 *   hovering or focusing a tab swaps the menu photo.
 * - The photos are matched to tabs by that link path (/kostaryka/, /panama/, /nikaragua/).
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Menu
{
    const OPTIONS_PAGE_SLUG = "global-settings";

    /** ACF field name => path of the country page the tab links to */
    const COUNTRIES = [
        "kdc_menu_image_kostaryka" => ["label" => "Kostaryka", "path" => "/kostaryka/"],
        "kdc_menu_image_panama" => ["label" => "Panama", "path" => "/panama/"],
        "kdc_menu_image_nikaragua" => ["label" => "Nikaragua", "path" => "/nikaragua/"],
        // Tab "Na wasz sposób": its link is /oferta/#na-wasz-sposob, the hash is ignored
        "kdc_menu_image_na_wasz_sposob" => ["label" => "Na wasz sposób", "path" => "/oferta/"],
    ];

    public static function init()
    {
        add_action("acf/init", [__CLASS__, "register_fields"]);
        add_action("wp_enqueue_scripts", [__CLASS__, "enqueue"], 20);
    }

    public static function register_fields()
    {
        if (!function_exists("acf_add_local_field_group")) {
            return;
        }

        $fields = [
            [
                "key" => "field_kdc_menu_note",
                "label" => "",
                "name" => "",
                "type" => "message",
                "message" =>
                    "Zdjęcia w menu \"Nasza oferta\" (wersja na komputer). Zdjęcie zmienia się po najechaniu na pozycję menu (kraj lub \"Na wasz sposób\"). Puste pole: wyświetla się zdjęcie domyślne z nagłówka (tukan). Najlepiej zdjęcie pionowe, min. 800 px szerokości.",
                "esc_html" => 1,
            ],
        ];

        foreach (self::COUNTRIES as $name => $country) {
            $fields[] = [
                "key" => "field_" . $name,
                "label" => "Zdjęcie: " . $country["label"],
                "name" => $name,
                "type" => "image",
                "return_format" => "id",
                "preview_size" => "medium",
                "library" => "all",
                "mime_types" => "jpg,jpeg,png,webp",
            ];
        }

        acf_add_local_field_group([
            "key" => "group_kdc_menu",
            "title" => "Menu \"Nasza oferta\"",
            "fields" => $fields,
            "location" => [
                [
                    [
                        "param" => "options_page",
                        "operator" => "==",
                        "value" => self::OPTIONS_PAGE_SLUG,
                    ],
                ],
            ],
            "position" => "normal",
            "style" => "default",
            "label_placement" => "top",
        ]);
    }

    /**
     * Photos keyed by country path: ["/panama/" => ["src", "srcset", "alt"]]. Empty fields are skipped.
     */
    public static function images()
    {
        $images = [];

        foreach (self::COUNTRIES as $name => $country) {
            $id = (int) get_option("options_" . $name, 0);
            if (!$id) {
                continue;
            }

            $src = wp_get_attachment_image_src($id, "large");
            if (!$src) {
                continue;
            }

            $images[$country["path"]] = [
                "src" => $src[0],
                "srcset" => (string) wp_get_attachment_image_srcset($id, "large"),
                "alt" => (string) get_post_meta($id, "_wp_attachment_image_alt", true),
            ];
        }

        return $images;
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
        if (is_admin()) {
            return;
        }
        // Breakdance visual editor: leave the header alone
        if (isset($_GET["breakdance"]) || isset($_GET["breakdance_iframe"])) {
            return;
        }

        wp_enqueue_style(
            "kdc-menu",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . "dist/menu.css",
            [],
            self::asset_version("dist/menu.css"),
        );

        wp_enqueue_script(
            "kdc-menu",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . "dist/menu.js",
            [],
            self::asset_version("dist/menu.js"),
            ["in_footer" => true, "strategy" => "defer"],
        );

        wp_localize_script("kdc-menu", "kdcMenuData", [
            "images" => (object) self::images(),
        ]);
    }
}
