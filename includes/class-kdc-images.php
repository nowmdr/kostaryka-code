<?php
/**
 * Kostaryka Code - lighter photos on phones.
 *
 * Breakdance prints every responsive image with sizes="(max-width: Npx) 100vw, Npx"
 * (template elements/macros/srcset.twig, not filterable through WordPress). On a phone with a
 * 3x screen the browser then needs ~1170 px for a 390 px wide photo and downloads the 1536 px
 * file. This class adds one rule in front: on screens up to 767 px the photo counts as 50vw,
 * so a 3x phone picks the ~768 px file (about 2x density, the usual "retina" level) and a
 * quarter of the pixels. Desktop and tablet rules stay as they are.
 *
 * Runs on the final HTML that FlyingPress optimises and caches (filter
 * flying_press_optimization:after), so it covers every cached page. The same rule is added to
 * imagesizes of FlyingPress's <link rel="preload" as="image">, so the preload and the <img>
 * choose the same file (otherwise the phone would download two files).
 *
 * FlyingPress marks lazy images with sizes="auto" and no fallback; browsers without sizes=auto
 * support (Safari, and every browser on iPhone) read that as 100vw and take the largest file.
 * They get the fallback "auto, (max-width: 767px) 50vw, 100vw"; browsers with support keep
 * using "auto".
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Images
{
    /** Rule added in front of Breakdance's sizes on phones. */
    const MOBILE_RULE = "(max-width: 767px) 50vw, ";

    public static function init()
    {
        add_filter("flying_press_optimization:after", [__CLASS__, "cap_mobile_sizes"], 20);
    }

    /**
     * @param string $html Final page HTML.
     * @return string
     */
    public static function cap_mobile_sizes($html)
    {
        if (!is_string($html) || $html === "") {
            return $html;
        }

        // sizes="(max-width: 1536px) 100vw, 1536px" and imagesizes='...' with either quote.
        $pattern = '/(\s(?:sizes|imagesizes)=)(["\'])\(max-width:\s*(\d+)px\)\s*100vw,\s*\3px\2/i';

        $result = preg_replace_callback(
            $pattern,
            function ($m) {
                return $m[1] . $m[2] . self::MOBILE_RULE . "(max-width: " . $m[3] . "px) 100vw, " . $m[3] . "px" . $m[2];
            },
            $html
        );
        if (!is_string($result)) {
            return $html;
        }

        // FlyingPress writes sizes="auto" (no fallback) on lazy images.
        // - Phone copy of the cache (FlyingPress "cache_mobile", built with a phone user agent,
        //   wp_is_mobile() true): drop "auto". With "auto" a 3x phone takes ~3x the shown width
        //   (the 1152-1536 px file); the explicit rule caps it at ~2x (the 768 px file).
        // - Desktop copy: keep "auto" first and add a fallback for browsers without sizes=auto.
        $replacement = function_exists("wp_is_mobile") && wp_is_mobile()
            ? '$1$2' . self::MOBILE_RULE . '100vw$2'
            : '$1$2auto, ' . self::MOBILE_RULE . '100vw$2';
        $auto = preg_replace('/(\ssizes=)(["\'])auto\2/i', $replacement, $result);

        return is_string($auto) ? $auto : $result;
    }
}
