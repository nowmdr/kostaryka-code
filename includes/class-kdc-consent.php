<?php
/**
 * Kostaryka Code - cookie consent (analytics and marketing tags only after the visitor agrees).
 *
 * One consent ("Akceptuję") covers everything non-essential (owner decision 2026-11-26):
 * - PixelYourSite (GA4 + Meta Pixel, configured in its own settings) is held back through its
 *   GDPR API: the filters pys_disable_by_gdpr / pys_disable_all_cookie return true until the
 *   kdc_consent cookie holds a "yes". PixelYourSite's "GDPR AJAX" option must be on, so the
 *   check runs through admin-ajax and works behind a page cache. consent.js calls
 *   window.pys.Utils.loadPixels() right after "Akceptuję".
 * - Google Tag Manager container (field kdc_gtm_id or constant KDC_GTM_ID), loaded by consent.js.
 * - Our own GA4 loader (field kdc_ga_measurement_id): leave it empty while PixelYourSite sends GA4.
 *
 * - The measurement ID comes from the ACF options page "Ustawienia Globalne" (field
 *   kdc_ga_measurement_id) or, if defined, from the constant KDC_GA_MEASUREMENT_ID in
 *   wp-config.php (the constant wins). No ID = no analytics. The banner is then shown only
 *   while the switch "Pokaż baner także bez ID" is on (temporary default: on, so the look
 *   can be checked before Google Analytics exists; the buttons only save the choice).
 * - This file only prints the banner markup and loads dist/consent.js + dist/consent.css.
 *   The script itself decides: nothing from Google is requested before "Akceptuję".
 * - The banner is printed on every front-end page (not only where main.js is loaded).
 *
 * No secrets live here: a GA measurement ID is public by design.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Consent
{
    const OPTIONS_PAGE_SLUG = "global-settings";
    const DEFAULT_POLICY_PATH = "/polityka-prywatnosci/";
    const DEFAULT_TITLE = "Pliki cookies";
    const DEFAULT_TEXT = "Za Twoją zgodą włączymy narzędzia analityczne i marketingowe Google (Analytics, Tag Manager) oraz Meta (Piksel Meta), aby sprawdzać, jak korzystasz ze strony, i mierzyć skuteczność naszych reklam. Bez zgody nie zbieramy tych danych, a strona działa tak samo. Wybór możesz zmienić w każdej chwili.";
    const COOKIE_NAME = "kdc_consent";
    const COOKIE_SCHEMA = 1;

    public static function init()
    {
        add_action("acf/init", [__CLASS__, "register_fields"]);
        add_action("wp_enqueue_scripts", [__CLASS__, "enqueue"], 20);
        add_action("wp_footer", [__CLASS__, "render_banner"], 5);
        add_shortcode("kdc_cookie_settings", [__CLASS__, "shortcode_settings"]);

        // PixelYourSite GDPR API: no pixels and no PixelYourSite cookies without consent
        add_filter("pys_disable_by_gdpr", [__CLASS__, "pys_block"], 20);
        add_filter("pys_disable_all_cookie", [__CLASS__, "pys_block"], 20);
    }

    /**
     * Filter callback for PixelYourSite: true (= disabled) while there is no valid consent.
     *
     * Page HTML is always rendered as "no consent", so a page cache (FlyingPress, since
     * 2026-11-26) stores the same safe HTML for every visitor and never serves a consenting
     * visitor's render to others. The per-visitor decision comes from PixelYourSite's own
     * uncached requests: the GDPR AJAX check (pys_get_gdpr_filters_values, admin-ajax) and its
     * REST endpoint (pys/v1/dynamic-options).
     */
    public static function pys_block($disabled)
    {
        if ((bool) $disabled) {
            return true;
        }
        $per_visitor_request = wp_doing_ajax() || (defined("REST_REQUEST") && REST_REQUEST);
        if (!$per_visitor_request) {
            return true;
        }
        return !self::has_consent();
    }

    /**
     * Server-side reading of the consent cookie written by consent.js:
     * {"v":1,"analytics":true,"g":1,"t":...}. A "yes" saved while no tracker was configured
     * (g = 0, preview banner) does not count.
     */
    public static function has_consent()
    {
        if (empty($_COOKIE[self::COOKIE_NAME])) {
            return false;
        }
        $data = json_decode(wp_unslash($_COOKIE[self::COOKIE_NAME]), true);
        if (!is_array($data)) {
            $data = json_decode(rawurldecode(wp_unslash($_COOKIE[self::COOKIE_NAME])), true);
        }

        return is_array($data) &&
            (int) ($data["v"] ?? 0) === self::COOKIE_SCHEMA &&
            ($data["analytics"] ?? false) === true &&
            (int) ($data["g"] ?? 0) === 1;
    }

    /* ------------------------------------------------------------------
     * Settings
     * ---------------------------------------------------------------- */

    public static function register_fields()
    {
        if (!function_exists("acf_add_local_field_group")) {
            return;
        }

        acf_add_local_field_group([
            "key" => "group_kdc_consent",
            "title" => "Cookies i analityka",
            "fields" => [
                [
                    "key" => "field_kdc_consent_note",
                    "label" => "",
                    "name" => "",
                    "type" => "message",
                    "message" =>
                        "Google Analytics, Piksel Meta (wtyczka PixelYourSite) i Google Tag Manager uruchamiają się dopiero po kliknięciu \"Akceptuję\" w banerze cookies. GA4 i Piksel Meta ustawia się we wtyczce PixelYourSite (opcja \"GDPR AJAX\" musi być włączona); wtedy pole \"ID pomiaru Google Analytics 4\" poniżej zostaw puste, żeby GA nie liczył wizyt podwójnie. Baner wyświetla się, gdy działa PixelYourSite, jest ustawione ID GTM lub GA, albo przy włączonym przełączniku poniżej. ID można też zdefiniować w wp-config.php jako KDC_GTM_ID i KDC_GA_MEASUREMENT_ID (stała ma pierwszeństwo).",
                    "esc_html" => 1,
                ],
                [
                    "key" => "field_kdc_consent_title",
                    "label" => "Nagłówek baneru",
                    "name" => "kdc_consent_title",
                    "type" => "text",
                    "instructions" =>
                        "Pole puste: używany jest tekst domyślny.",
                    "placeholder" => self::DEFAULT_TITLE,
                ],
                [
                    "key" => "field_kdc_consent_text",
                    "label" => "Tekst baneru (przed linkiem do polityki prywatności)",
                    "name" => "kdc_consent_text",
                    "type" => "textarea",
                    "rows" => 4,
                    "new_lines" => "",
                    "instructions" =>
                        "Zwykły tekst, bez formatowania. Link \"Polityka prywatności\" dodawany jest automatycznie po tym tekście. Pole puste: używany jest tekst domyślny.",
                    "placeholder" => self::DEFAULT_TEXT,
                ],
                [
                    "key" => "field_kdc_consent_preview",
                    "label" => "Pokaż baner także bez ID Google Analytics",
                    "name" => "kdc_consent_banner_without_id",
                    "type" => "true_false",
                    "instructions" =>
                        "Włączone: baner cookies wyświetla się, nawet gdy ID Google Analytics jest puste (do sprawdzenia wyglądu; przyciski tylko zapamiętują wybór). Wyłączone: bez ID baner się nie wyświetla. Dopóki ustawienie nie zostanie zapisane, baner jest pokazywany jak przy włączonym.",
                    "default_value" => 1,
                    "ui" => 1,
                    "ui_on_text" => "Tak",
                    "ui_off_text" => "Nie",
                ],
                [
                    "key" => "field_kdc_ga_measurement_id",
                    "label" => "ID pomiaru Google Analytics 4",
                    "name" => "kdc_ga_measurement_id",
                    "type" => "text",
                    "instructions" =>
                        "Format: G-XXXXXXXXXX (Google Analytics → Administracja → Strumienie danych).",
                    "placeholder" => "G-XXXXXXXXXX",
                ],
                [
                    "key" => "field_kdc_gtm_id",
                    "label" => "ID kontenera Google Tag Manager",
                    "name" => "kdc_gtm_id",
                    "type" => "text",
                    "instructions" =>
                        "Format: GTM-XXXXXXX. Kontener ładuje się dopiero po zgodzie. Pole puste: GTM wyłączony.",
                    "placeholder" => "GTM-XXXXXXX",
                ],
            ],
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
     * GA4 measurement ID or an empty string. Only the form G-XXXXXXXX is accepted.
     */
    public static function ga_id()
    {
        $id =
            defined("KDC_GA_MEASUREMENT_ID") && KDC_GA_MEASUREMENT_ID
                ? KDC_GA_MEASUREMENT_ID
                : get_option("options_kdc_ga_measurement_id", "");

        $id = strtoupper(trim((string) $id));

        return preg_match("/^G-[A-Z0-9]{4,20}$/", $id) ? $id : "";
    }

    /**
     * Google Tag Manager container ID or an empty string. Only the form GTM-XXXXXXX is accepted.
     */
    public static function gtm_id()
    {
        $id =
            defined("KDC_GTM_ID") && KDC_GTM_ID
                ? KDC_GTM_ID
                : get_option("options_kdc_gtm_id", "");

        $id = strtoupper(trim((string) $id));

        return preg_match("/^GTM-[A-Z0-9]{4,12}$/", $id) ? $id : "";
    }

    /**
     * PixelYourSite (free or Pro) is active and will wait for our consent.
     */
    public static function pys_active()
    {
        return defined("PYS_FREE_VERSION") || defined("PYS_VERSION");
    }

    /**
     * Something non-essential is configured (a "yes" then gets g = 1 in the cookie).
     */
    public static function has_trackers()
    {
        return self::ga_id() !== "" || self::gtm_id() !== "" || self::pys_active();
    }

    /**
     * The banner is needed only when something non-essential can run, on the public site.
     */
    public static function enabled()
    {
        if (is_admin() || is_feed() || is_robots() || wp_doing_ajax()) {
            return false;
        }
        if (function_exists("is_customize_preview") && is_customize_preview()) {
            return false;
        }
        // Breakdance visual editor (iframe) - no banner while editing
        if (isset($_GET["breakdance"]) || isset($_GET["breakdance_iframe"])) {
            return false;
        }

        return (bool) apply_filters(
            "kdc_consent_enabled",
            self::has_trackers() || self::banner_without_id(),
        );
    }

    /**
     * "Show the banner without a GA ID" switch. Not saved yet = on (temporary default for the look check).
     */
    public static function banner_without_id()
    {
        $value = get_option("options_kdc_consent_banner_without_id", null);
        if ($value === null || $value === false || $value === "") {
            return true;
        }
        return (bool) (int) $value;
    }

    /**
     * Banner heading / text from the options page; the default when the field is empty.
     */
    private static function text_option($name, $default)
    {
        $value = trim(wp_strip_all_tags((string) get_option("options_" . $name, "")));

        return $value !== "" ? $value : $default;
    }

    public static function title()
    {
        return self::text_option("kdc_consent_title", self::DEFAULT_TITLE);
    }

    public static function text()
    {
        return self::text_option("kdc_consent_text", self::DEFAULT_TEXT);
    }

    public static function policy_url()
    {
        $url = function_exists("get_privacy_policy_url")
            ? get_privacy_policy_url()
            : "";
        if (!$url) {
            $url = home_url(self::DEFAULT_POLICY_PATH);
        }

        return apply_filters("kdc_consent_policy_url", $url);
    }

    /* ------------------------------------------------------------------
     * Front end
     * ---------------------------------------------------------------- */

    private static function asset_version($relative_path)
    {
        $file = KOSTARYKA_TRIP_MAP_PLUGIN_DIR . $relative_path;

        return file_exists($file)
            ? KOSTARYKA_TRIP_MAP_VERSION . "." . filemtime($file)
            : KOSTARYKA_TRIP_MAP_VERSION;
    }

    public static function enqueue()
    {
        if (!self::enabled()) {
            return;
        }

        wp_enqueue_style(
            "kdc-consent",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . "dist/consent.css",
            [],
            self::asset_version("dist/consent.css"),
        );

        wp_enqueue_script(
            "kdc-consent",
            KOSTARYKA_TRIP_MAP_PLUGIN_URL . "dist/consent.js",
            [],
            self::asset_version("dist/consent.js"),
            ["in_footer" => true, "strategy" => "defer"],
        );
    }

    public static function render_banner()
    {
        if (!self::enabled()) {
            return;
        }
        ?>
        <div id="kdc-cookie-banner" class="kdc-cookie" role="region" aria-label="Zgoda na pliki cookies" data-ga-id="<?php echo esc_attr(self::ga_id()); ?>" data-gtm-id="<?php echo esc_attr(self::gtm_id()); ?>" data-pys="<?php echo self::pys_active() ? "1" : "0"; ?>" data-trackers="<?php echo self::has_trackers() ? "1" : "0"; ?>" hidden>
            <div class="kdc-cookie__text">
                <p class="kdc-cookie__title"><?php echo esc_html(self::title()); ?></p>
                <p class="kdc-cookie__desc">
                    <?php echo esc_html(self::text()); ?>
                    <a class="kdc-cookie__link" href="<?php echo esc_url(self::policy_url()); ?>">Polityka prywatności</a>
                </p>
                <p class="kdc-cookie__status" data-kdc-status data-text-granted="Aktualny wybór: zgoda udzielona." data-text-denied="Aktualny wybór: brak zgody." hidden></p>
            </div>
            <div class="kdc-cookie__actions">
                <button type="button" class="kdc-cookie__btn kdc-cookie__btn--deny" data-kdc-consent="deny">Odrzucam</button>
                <button type="button" class="kdc-cookie__btn kdc-cookie__btn--accept" data-kdc-consent="accept">Akceptuję</button>
            </div>
        </div>
        <?php
    }

    /**
     * [kdc_cookie_settings label="Ustawienia cookies"] - a button that reopens the banner.
     * A plain link with href="#cookie-settings" (e.g. in the Breakdance footer) works too.
     */
    public static function shortcode_settings($atts)
    {
        $atts = shortcode_atts(
            ["label" => "Ustawienia cookies"],
            $atts,
            "kdc_cookie_settings",
        );

        return '<button type="button" class="kdc-cookie-settings" data-kdc-cookie-settings>' .
            esc_html($atts["label"]) .
            "</button>";
    }
}
