<?php
/**
 * Kostaryka Code - second login step for administrators (2.8.0).
 *
 * After a correct password on wp-login.php an administrator (capability manage_options) does
 * not get the login cookie yet. The site e-mails a 6-digit code to the account address (sent
 * through WP Mail SMTP like the form mails) and shows a code form. The code is valid for
 * 10 minutes, 5 wrong tries end the attempt. The visitor can tick "trust this device for 30
 * days": a signed cookie, sent only to wp-login.php, then skips the code on that browser; a
 * password change makes the cookie invalid.
 *
 * Not affected: application passwords (REST, the agent's MCP access), XML-RPC (blocked on the
 * server), WP-CLI, cron. Only the interactive login through wp_signon() fires wp_login.
 *
 * No third-party plugin and no phone app: the owner asked for 2FA without extra plugins
 * (2026-11-27).
 *
 * Switch off (for example when mail stops working): define KDC_2FA_DISABLE as true in
 * wp-config.php.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Two_Factor
{
    const META = "_kdc_2fa_pending";
    const CODE_TTL = 600; // 10 minutes
    const MAX_TRIES = 5;
    const TRUST_COOKIE = "kdc_2fa_trust";
    const TRUST_DAYS = 30;

    /** @var string|null Session token of the cookie wp_signon() just set. */
    private static $new_token = null;

    public static function init()
    {
        if (defined("KDC_2FA_DISABLE") && KDC_2FA_DISABLE) {
            return;
        }
        add_action("set_logged_in_cookie", [__CLASS__, "remember_token"], 10, 6);
        add_action("wp_login", [__CLASS__, "on_login"], 1, 2);
        add_action("login_form_kdc_2fa", [__CLASS__, "handle_code"]);
    }

    /**
     * Administrators need the second step. Filter kdc_2fa_required can widen or narrow it.
     */
    public static function required($user)
    {
        $need = $user instanceof WP_User && user_can($user, "manage_options");
        return (bool) apply_filters("kdc_2fa_required", $need, $user);
    }

    public static function remember_token($cookie, $expire, $expiration, $user_id, $scheme, $token = "")
    {
        self::$new_token = $token;
    }

    /* ------------------------------------------------------------------
     * Step 1: password accepted
     * ---------------------------------------------------------------- */

    public static function on_login($user_login, $user)
    {
        if (!self::required($user)) {
            return;
        }
        if ((defined("XMLRPC_REQUEST") && XMLRPC_REQUEST) || (defined("REST_REQUEST") && REST_REQUEST) || (defined("WP_CLI") && WP_CLI)) {
            return;
        }
        if (self::trusted_device($user)) {
            return;
        }

        // Undo the login that wp_signon() has just done.
        wp_clear_auth_cookie();
        if (self::$new_token) {
            WP_Session_Tokens::get_instance($user->ID)->destroy(self::$new_token);
        }
        wp_set_current_user(0);

        // The code form needs wp-login.php (login_header). Another login form gets no session.
        if (!function_exists("login_header")) {
            wp_die("Zaloguj się przez stronę logowania: " . esc_html(wp_login_url()), "Logowanie", ["response" => 403]);
        }

        $code = (string) random_int(100000, 999999);
        $token = wp_generate_password(32, false, false);
        $remember = !empty($_POST["rememberme"]);
        $redirect = isset($_REQUEST["redirect_to"]) ? wp_unslash($_REQUEST["redirect_to"]) : admin_url();
        $interim = !empty($_REQUEST["interim-login"]);

        update_user_meta($user->ID, self::META, [
            "token" => self::hash($token),
            "code" => self::hash($code),
            "expires" => time() + self::CODE_TTL,
            "tries" => 0,
            "remember" => $remember,
        ]);

        $sent = self::send_code($user, $code);

        self::render_form($user->ID, $token, $redirect, $interim, $sent ? "" : "Nie udało się wysłać e-maila z kodem. Spróbuj zalogować się ponownie albo skontaktuj się z administratorem strony.");
        exit();
    }

    private static function send_code($user, $code)
    {
        $site = wp_specialchars_decode(get_bloginfo("name"), ENT_QUOTES);
        $subject = "Kod logowania: " . $code . " (" . $site . ")";
        $body =
            "Dzień dobry,\n\n" .
            "ktoś (prawdopodobnie Ty) zalogował się hasłem do panelu strony " . home_url("/") . " jako " . $user->user_login . ".\n\n" .
            "Kod potwierdzający: " . $code . "\n\n" .
            "Kod jest ważny 10 minut. Jeśli to nie Ty, zmień hasło do konta.\n";
        return wp_mail($user->user_email, $subject, $body);
    }

    /* ------------------------------------------------------------------
     * Step 2: code form
     * ---------------------------------------------------------------- */

    private static function render_form($user_id, $token, $redirect, $interim, $error = "")
    {
        $GLOBALS["interim_login"] = $interim;
        $errors = new WP_Error();
        if ($error !== "") {
            $errors->add("kdc_2fa", esc_html($error));
        }
        login_header("Kod logowania", '<p class="message">Wysłaliśmy 6-cyfrowy kod na adres e-mail tego konta. Wpisz go poniżej (kod jest ważny 10 minut).</p>', $errors);
        ?>
        <form name="kdc2faform" id="loginform" action="<?php echo esc_url(site_url("wp-login.php?action=kdc_2fa", "login_post")); ?>" method="post" autocomplete="off">
            <p>
                <label for="kdc_2fa_code">Kod z e-maila</label>
                <input type="text" name="kdc_2fa_code" id="kdc_2fa_code" class="input" value="" size="20" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" autofocus required />
            </p>
            <p class="forgetmenot">
                <input name="kdc_2fa_trust" type="checkbox" id="kdc_2fa_trust" value="1" />
                <label for="kdc_2fa_trust">Zaufaj temu urządzeniu przez <?php echo (int) self::TRUST_DAYS; ?> dni</label>
            </p>
            <input type="hidden" name="kdc_2fa_user" value="<?php echo (int) $user_id; ?>" />
            <input type="hidden" name="kdc_2fa_token" value="<?php echo esc_attr($token); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>" />
            <?php if ($interim) : ?>
                <input type="hidden" name="interim-login" value="1" />
            <?php endif; ?>
            <p class="submit">
                <input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="Zaloguj" />
            </p>
        </form>
        <p id="nav"><a href="<?php echo esc_url(wp_login_url()); ?>">Wróć do logowania (nowy kod)</a></p>
        <?php
        login_footer("kdc_2fa_code");
    }

    public static function handle_code()
    {
        if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
            wp_safe_redirect(wp_login_url());
            exit();
        }
        $user_id = isset($_POST["kdc_2fa_user"]) ? (int) $_POST["kdc_2fa_user"] : 0;
        $token = isset($_POST["kdc_2fa_token"]) ? (string) wp_unslash($_POST["kdc_2fa_token"]) : "";
        $code = isset($_POST["kdc_2fa_code"]) ? preg_replace("/\D/", "", (string) wp_unslash($_POST["kdc_2fa_code"])) : "";
        $redirect = isset($_POST["redirect_to"]) ? wp_unslash($_POST["redirect_to"]) : admin_url();
        $interim = !empty($_POST["interim-login"]);

        $user = $user_id ? get_userdata($user_id) : false;
        $state = $user ? get_user_meta($user_id, self::META, true) : null;

        if (!$user || !is_array($state) || !hash_equals((string) $state["token"], self::hash($token))) {
            self::fail_to_login("Sesja logowania wygasła. Zaloguj się ponownie.");
        }
        if (time() > (int) $state["expires"]) {
            delete_user_meta($user_id, self::META);
            self::fail_to_login("Kod wygasł. Zaloguj się ponownie, a wyślemy nowy kod.");
        }
        if (!hash_equals((string) $state["code"], self::hash($code))) {
            $state["tries"] = (int) $state["tries"] + 1;
            if ($state["tries"] >= self::MAX_TRIES) {
                delete_user_meta($user_id, self::META);
                self::fail_to_login("Za dużo błędnych prób. Zaloguj się ponownie.");
            }
            update_user_meta($user_id, self::META, $state);
            self::render_form($user_id, $token, $redirect, $interim, "Nieprawidłowy kod. Pozostało prób: " . (self::MAX_TRIES - $state["tries"]) . ".");
            exit();
        }

        // Correct code.
        delete_user_meta($user_id, self::META);
        wp_set_auth_cookie($user_id, !empty($state["remember"]), is_ssl());
        wp_set_current_user($user_id);
        if (!empty($_POST["kdc_2fa_trust"])) {
            self::set_trust_cookie($user);
        }

        if ($interim) {
            $GLOBALS["interim_login"] = "success";
            login_header("", '<p class="message">Zalogowano.</p>');
            echo "</div>";
            do_action("login_footer");
            echo "</body></html>";
            exit();
        }

        $redirect = apply_filters("login_redirect", $redirect ?: admin_url(), $redirect, $user);
        wp_safe_redirect($redirect ?: admin_url());
        exit();
    }

    private static function fail_to_login($message)
    {
        login_header("Kod logowania", "", new WP_Error("kdc_2fa", esc_html($message)));
        echo '<p id="nav"><a href="' . esc_url(wp_login_url()) . '">Zaloguj się</a></p>';
        login_footer();
        exit();
    }

    /* ------------------------------------------------------------------
     * Trusted device
     * ---------------------------------------------------------------- */

    private static function trust_sig($user, $expires)
    {
        // The password hash is part of the key: a password change invalidates the cookie.
        return hash_hmac("sha256", $user->ID . "|" . $expires, wp_salt("auth") . substr((string) $user->user_pass, -12));
    }

    private static function set_trust_cookie($user)
    {
        $expires = time() + self::TRUST_DAYS * DAY_IN_SECONDS;
        $value = $user->ID . "|" . $expires . "|" . self::trust_sig($user, $expires);
        setcookie(self::TRUST_COOKIE, $value, [
            "expires" => $expires,
            "path" => "/wp-login.php",
            "domain" => COOKIE_DOMAIN ?: "",
            "secure" => is_ssl(),
            "httponly" => true,
            "samesite" => "Lax",
        ]);
    }

    private static function trusted_device($user)
    {
        if (empty($_COOKIE[self::TRUST_COOKIE])) {
            return false;
        }
        $parts = explode("|", (string) $_COOKIE[self::TRUST_COOKIE]);
        if (count($parts) !== 3) {
            return false;
        }
        [$uid, $expires, $sig] = $parts;
        if ((int) $uid !== (int) $user->ID || (int) $expires < time()) {
            return false;
        }
        return hash_equals(self::trust_sig($user, (int) $expires), $sig);
    }

    private static function hash($value)
    {
        return hash_hmac("sha256", (string) $value, wp_salt("auth"));
    }
}
