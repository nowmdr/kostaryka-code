<?php
/**
 * Kostaryka Code - WordPress hardening (2.8.1).
 *
 * The owner asked to close everything bots use to get in or to spam (another project of the
 * owner got mass user registrations and mail spam). Users are added only by hand. This class:
 *
 * 1. Registration stays closed and new users get the lowest role, even if the options are
 *    changed later (pre_option filters for users_can_register and default_role).
 * 2. REST user routes (/wp/v2/users...) are removed for visitors who are not logged in, so
 *    login names cannot be read (single-user route answered with the admin login before).
 * 3. Login brute force: 5 failed logins from one IP within 15 minutes lock that IP out of
 *    wp-login.php for 15 minutes (even with a correct password). The real visitor IP is
 *    REMOTE_ADDR on this host (checked 2026-11-27).
 * 4. Login errors no longer tell whether the login name exists.
 * 5. Password reset: at most 3 requests per IP per hour.
 * 6. An e-mail to the site admin address when any user account is created or gets the
 *    administrator role.
 * 7. Comments, pingbacks and XML-RPC are off in code as well (.htaccess blocks the files).
 *
 * Application passwords (the agent's MCP access) do not go through the login form or the
 * "authenticate" filter, so they are not counted or locked here.
 *
 * Switch off: define KDC_HARDENING_DISABLE as true in wp-config.php.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Hardening
{
    const FAIL_MAX = 5;
    const FAIL_WINDOW = 900; // 15 minutes
    const RESET_MAX = 3;
    const RESET_WINDOW = 3600; // 1 hour

    public static function init()
    {
        if (defined("KDC_HARDENING_DISABLE") && KDC_HARDENING_DISABLE) {
            return;
        }

        // 1. Registration closed, lowest default role.
        add_filter("pre_option_users_can_register", [__CLASS__, "zero"]);
        add_filter("pre_option_default_role", [__CLASS__, "subscriber"]);

        // 2. No user list or user details over REST without login.
        add_filter("rest_endpoints", [__CLASS__, "hide_user_routes"]);

        // 3 and 4. Login lockout and neutral errors.
        add_filter("authenticate", [__CLASS__, "check_login"], 99, 3);
        add_action("wp_login_failed", [__CLASS__, "count_failure"]);
        // Priority 0: before the e-mail code step (Kostaryka_Two_Factor, priority 1) exits.
        add_action("wp_login", [__CLASS__, "clear_failures"], 0);

        // 5. Password reset rate limit.
        add_action("lostpassword_post", [__CLASS__, "limit_reset"], 10, 1);

        // 6. Notices about new accounts and new administrators.
        add_action("user_register", [__CLASS__, "notify_new_user"], 99, 1);
        add_action("set_user_role", [__CLASS__, "notify_role"], 99, 3);

        // 7. Comments, pings, XML-RPC.
        add_filter("comments_open", "__return_false", 99);
        add_filter("pings_open", "__return_false", 99);
        add_filter("xmlrpc_enabled", "__return_false");
        add_filter("wp_headers", [__CLASS__, "drop_pingback_header"]);
    }

    public static function zero()
    {
        return "0";
    }

    public static function subscriber()
    {
        return "subscriber";
    }

    public static function hide_user_routes($endpoints)
    {
        if (is_user_logged_in()) {
            return $endpoints;
        }
        foreach (array_keys($endpoints) as $route) {
            if (strpos($route, "/wp/v2/users") === 0) {
                unset($endpoints[$route]);
            }
        }
        return $endpoints;
    }

    /* ------------------------------------------------------------------
     * Login lockout
     * ---------------------------------------------------------------- */

    private static function ip()
    {
        $ip = isset($_SERVER["REMOTE_ADDR"]) ? (string) $_SERVER["REMOTE_ADDR"] : "";
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : "unknown";
    }

    private static function key($prefix)
    {
        return "kdc_" . $prefix . "_" . md5(self::ip());
    }

    /**
     * Runs after the password check (priority 99).
     */
    public static function check_login($user, $username = "", $password = "")
    {
        // An empty form (first load of wp-login.php) is not an attempt.
        if ($username === "" && $password === "") {
            return $user;
        }
        $fails = (int) get_transient(self::key("lf"));
        if ($fails >= self::FAIL_MAX) {
            return new WP_Error("kdc_locked", "Za dużo nieudanych prób logowania. Spróbuj ponownie za 15 minut.");
        }
        if (is_wp_error($user) && in_array($user->get_error_code(), ["invalid_username", "invalid_email", "incorrect_password", "invalidcombo"], true)) {
            return new WP_Error("kdc_invalid_login", "Nieprawidłowy login lub hasło.");
        }
        return $user;
    }

    public static function count_failure($username = "")
    {
        $key = self::key("lf");
        $fails = (int) get_transient($key) + 1;
        set_transient($key, $fails, self::FAIL_WINDOW);
    }

    public static function clear_failures()
    {
        delete_transient(self::key("lf"));
    }

    /* ------------------------------------------------------------------
     * Password reset limit
     * ---------------------------------------------------------------- */

    public static function limit_reset($errors)
    {
        $key = self::key("lp");
        $count = (int) get_transient($key);
        if ($count >= self::RESET_MAX) {
            if ($errors instanceof WP_Error) {
                $errors->add("kdc_reset_limit", "Za dużo próśb o nowe hasło. Spróbuj ponownie za godzinę.");
            }
            return;
        }
        set_transient($key, $count + 1, self::RESET_WINDOW);
    }

    /* ------------------------------------------------------------------
     * Notices
     * ---------------------------------------------------------------- */

    private static function notify($subject, $lines)
    {
        $to = get_option("admin_email");
        if (!$to) {
            return;
        }
        $body = implode("\n", $lines) . "\n\nStrona: " . home_url("/") . "\nIP: " . self::ip() . "\nCzas (UTC): " . gmdate("Y-m-d H:i:s") . "\n\nJeśli to nie Ty, sprawdź Użytkownicy w panelu WordPress.\n";
        wp_mail($to, $subject, $body);
    }

    public static function notify_new_user($user_id)
    {
        $u = get_userdata($user_id);
        if (!$u) {
            return;
        }
        self::notify("Nowe konto na stronie: " . $u->user_login, [
            "Utworzono nowe konto użytkownika.",
            "Login: " . $u->user_login,
            "E-mail: " . $u->user_email,
            "Rola: " . implode(", ", (array) $u->roles),
        ]);
    }

    public static function notify_role($user_id, $role, $old_roles = [])
    {
        if ($role !== "administrator" || in_array("administrator", (array) $old_roles, true)) {
            return;
        }
        $u = get_userdata($user_id);
        self::notify("Nowy administrator na stronie: " . ($u ? $u->user_login : $user_id), [
            "Konto otrzymało rolę administratora.",
            "Login: " . ($u ? $u->user_login : $user_id),
        ]);
    }

    public static function drop_pingback_header($headers)
    {
        unset($headers["X-Pingback"]);
        return $headers;
    }
}
