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

    /** Width the fallback src should have (what a phone usually picks from srcset). */
    const SRC_TARGET_WIDTH = 768;

    public static function init()
    {
        add_filter("flying_press_optimization:after", [__CLASS__, "cap_mobile_sizes"], 20);
        // After the WebP rewrite (30), so src and srcset hold the same URLs.
        add_filter("flying_press_optimization:after", [__CLASS__, "smaller_fallback_src"], 40);
        // First thing in <head>: must run before imagesloaded.pkgd.min.js defines the global.
        add_action("wp_head", [__CLASS__, "print_lazy_guard"], 1);
        add_action("wp_head", [__CLASS__, "print_slider_preload"], 2);
    }

    /**
     * Native lazy loading in a slider loads a slide only when it is about to scroll into view,
     * so while swiping the visitor saw photos appear (2.7.2 measurement in WebKit: when a
     * slider reached the screen, 1-2 of its 4-11 photos were loaded). Owner's wish: when the
     * visitor gets near a slider, all its slides load; nothing loads while the page header is
     * still on screen.
     *
     * An IntersectionObserver watches every .swiper with a margin of one screen above and
     * below. When a slider enters that zone, its own lazy images switch to loading="eager"
     * (the browser starts them at once). For a slider nested in another one, only the image
     * of its first slide is loaded with the outer slider; the rest load when the nested
     * slider itself gets near. sizes="auto" is valid only with lazy loading, so it is replaced
     * by the shown width in px (desktop cache copy); without that the browser would use 100vw.
     */
    public static function print_slider_preload()
    {
        if (is_admin() || (defined("KDC_SLIDER_PRELOAD_DISABLE") && KDC_SLIDER_PRELOAD_DISABLE)) {
            return;
        }
        $js = <<<'JS'
(function(){function own(sw,img){return img.closest(".swiper")===sw;}
function eager(i){if(i.loading!=="lazy")return;var s=i.getAttribute("sizes");if(s&&/^\s*auto/i.test(s)){var w=Math.round(i.getBoundingClientRect().width||(i.parentNode&&i.parentNode.getBoundingClientRect().width)||0);i.setAttribute("sizes",w>0?w+"px":(s.replace(/^\s*auto\s*,?\s*/i,"")||"100vw"));}i.loading="eager";}
function start(){if(!("IntersectionObserver" in window))return;var io=new IntersectionObserver(function(es){es.forEach(function(e){if(!e.isIntersecting)return;var sw=e.target;io.unobserve(sw);Array.prototype.forEach.call(sw.querySelectorAll('img[loading="lazy"]'),function(i){if(own(sw,i))eager(i);});Array.prototype.forEach.call(sw.querySelectorAll(".swiper"),function(n){var f=n.querySelector(".swiper-slide");if(f)Array.prototype.forEach.call(f.querySelectorAll('img[loading="lazy"]'),function(i){if(own(n,i))eager(i);});});});},{rootMargin:"100% 0px"});Array.prototype.forEach.call(document.querySelectorAll(".swiper"),function(sw){io.observe(sw);});}
if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",start);}else{start();}})();
JS;
        echo "<script id=\"kdc-slider-preload\">" . $js . "</script>\n";
    }

    /**
     * Breakdance entrance animations (plugin/animations/entrance/js/entrance.js) call
     * imagesLoaded(document.body) to refresh ScrollTrigger once every image is loaded.
     * imagesLoaded downloads each image through a proxy Image(), which ignores
     * loading="lazy": on a page with entrance animations every photo of every slider and
     * gallery was downloaded at start (home on a phone in Chrome: 46 images, 4.2 MB before
     * any scrolling; Panama trip: 60 images, 4.8 MB).
     *
     * This guard wraps the global imagesLoaded when the library defines it. A call for the
     * whole body or html gets only images that are not lazy or already loaded; lazy images
     * load when the visitor gets near them (browser native lazy loading). A few gallery
     * images have no width/height and can move the layout when they load later; for those
     * ScrollTrigger is refreshed (debounced). Calls on other elements (galleries,
     * sliders, isotope) are unchanged.
     */
    public static function print_lazy_guard()
    {
        if (is_admin() || (defined("KDC_LAZY_GUARD_DISABLE") && KDC_LAZY_GUARD_DISABLE)) {
            return;
        }
        $js = <<<'JS'
(function(){var real,timer;function refresh(){clearTimeout(timer);timer=setTimeout(function(){var st=window.ScrollTrigger;if(st&&st.refresh){st.refresh();}},400);}
try{Object.defineProperty(window,"imagesLoaded",{configurable:true,get:function(){return real;},set:function(fn){if(typeof fn!=="function"){real=fn;return;}
var w=function(el){var a=Array.prototype.slice.call(arguments);if(el===document.body||el===document.documentElement){a[0]=Array.prototype.filter.call(el.querySelectorAll("img"),function(i){if(i.loading==="lazy"&&!i.complete){if(!i.getAttribute("width")||!i.getAttribute("height")){i.addEventListener("load",refresh,{once:true});}return false;}return true;});}return fn.apply(this,a);};
for(var k in fn){if(Object.prototype.hasOwnProperty.call(fn,k)){w[k]=fn[k];}}w.prototype=fn.prototype;real=w;}});}catch(e){}})();
JS;
        echo "<script id=\"kdc-lazy-guard\">" . $js . "</script>\n";
    }

    /**
     * Breakdance image elements print src = the full original next to a srcset. Browsers pick
     * from srcset, but imagesLoaded 4 (loaded by Breakdance for sliders and galleries) checks
     * every image by downloading its src, so each such photo was downloaded twice: the right
     * size plus the full original (300-600 KB). Point src to the srcset candidate closest to
     * 768 px (the smallest one that is at least that wide), which phones already use.
     *
     * @param string $html Final page HTML.
     * @return string
     */
    public static function smaller_fallback_src($html)
    {
        if (!is_string($html) || $html === "") {
            return $html;
        }

        $result = preg_replace_callback(
            "/<img\\b[^>]*>/i",
            function ($m) {
                $tag = $m[0];
                if (
                    !preg_match('/\ssrcset="([^"]+)"/i', $tag, $ss) ||
                    !preg_match('/\ssrc="([^"]+)"/i', $tag, $sm)
                ) {
                    return $tag;
                }
                $candidates = [];
                foreach (explode(",", $ss[1]) as $part) {
                    if (preg_match('/^\s*(\S+)\s+(\d+)w\s*$/', $part, $c)) {
                        $candidates[$c[1]] = (int) $c[2];
                    }
                }
                $src = $sm[1];
                // Only when src is one of the candidates and the widest one (the full file).
                if (!isset($candidates[$src]) || $candidates[$src] < max($candidates)) {
                    return $tag;
                }
                asort($candidates);
                $pick = null;
                foreach ($candidates as $url => $w) {
                    if ($w >= self::SRC_TARGET_WIDTH) {
                        $pick = $url;
                        break;
                    }
                }
                if ($pick === null || $pick === $src) {
                    return $tag;
                }
                return str_replace(' src="' . $src . '"', ' src="' . $pick . '"', $tag);
            },
            $html
        );

        return is_string($result) ? $result : $html;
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
