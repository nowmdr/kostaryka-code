<?php
/**
 * Kostaryka Code - slider dots as an indicator (2.7.4).
 *
 * Breakdance sliders always create clickable pagination dots (breakdance-swiper.js:
 * pagination.clickable is hard-coded true), and Swiper's a11y module turns each dot into
 * role="button" tabindex="0" with an aria-label. The design dots are 7x7 px, 13 px apart,
 * so Lighthouse reports "Touch targets do not have sufficient size or spacing" (axe
 * target-size: 24x24 px or 24 px spacing).
 *
 * The same sliders can be changed by their arrow buttons, by swiping or dragging, and by
 * the keyboard arrow keys (Swiper keyboard module, on by default in Breakdance). This script
 * keeps the dots as they look and work for pointer and touch (a tap on a dot still opens its
 * slide), but removes role, tabindex, aria-label and aria-current from them and marks the
 * dot row aria-hidden, so screen readers and the audit treat it as a visual indicator.
 * A MutationObserver repeats this after Swiper re-renders or updates the dots.
 *
 * Switch off: define KDC_SLIDER_DOTS_DISABLE as true in wp-config.php.
 */

if (!defined("ABSPATH")) {
    exit();
}

class Kostaryka_Slider_Dots
{
    public static function init()
    {
        add_action("wp_head", [__CLASS__, "print_script"], 3);
    }

    public static function print_script()
    {
        if (is_admin() || (defined("KDC_SLIDER_DOTS_DISABLE") && KDC_SLIDER_DOTS_DISABLE)) {
            return;
        }
        $js = <<<'JS'
(function(){var A=["role","tabindex","aria-label","aria-current"];
function strip(p){var bs=p.querySelectorAll(".swiper-pagination-bullet");for(var k=0;k<bs.length;k++){for(var j=0;j<A.length;j++){if(bs[k].hasAttribute(A[j]))bs[k].removeAttribute(A[j]);}}if(p.getAttribute("aria-hidden")!=="true")p.setAttribute("aria-hidden","true");}
function start(){if(!("MutationObserver" in window))return;Array.prototype.forEach.call(document.querySelectorAll(".swiper-pagination"),function(p){strip(p);new MutationObserver(function(){strip(p);}).observe(p,{childList:true,subtree:true,attributes:true,attributeFilter:A});});}
if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",start);}else{start();}})();
JS;
        echo "<script id=\"kdc-slider-dots\">" . $js . "</script>\n";
    }
}
