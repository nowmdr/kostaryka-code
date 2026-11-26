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
        add_action("wp_head", [__CLASS__, "print_position_script"], 4);
    }

    /**
     * Home country slider (".kdc-country-slider .custom-slider-v1"): the dots were placed by
     * ".custom-slider-v1 .swiper-pagination { bottom: 7vh; right: 20% }", while the white card
     * is centred vertically in a slider whose height is the window height minus 380 px. So the
     * gap between card and dots grew with the window: inside the card on a MacBook (1512x830),
     * 62 px below it at 1920x1080, 157 px at 2560x1300, and on tablets the dots sat under the
     * cookie banner; on the "Panama" slide (taller card) they touched the button.
     *
     * From 768 px up this script puts the dots 16 px below the active card and centred on it,
     * as in the Figma frame (card 567x438, dot row at y 454, centred). Layout offsets are used,
     * so slide transforms and entrance animations do not matter. (2.7.5 put the dots inside the
     * card; the owner rejected that on 2026-11-26.) It runs again on slide change, Swiper resize, window
     * load, web fonts ready and card size changes. Below 768 px the CSS rule stays in charge.
     *
     * Switch off: define KDC_SLIDER_DOTS_POSITION_DISABLE as true in wp-config.php.
     */
    public static function print_position_script()
    {
        if (is_admin() || (defined("KDC_SLIDER_DOTS_POSITION_DISABLE") && KDC_SLIDER_DOTS_POSITION_DISABLE)) {
            return;
        }
        $js = <<<'JS'
(function(){
function off(el,stop){var t=0,l=0;while(el&&el!==stop){t+=el.offsetTop;l+=el.offsetLeft;el=el.offsetParent;}return el===stop?{t:t,l:l}:null;}
function place(root){var sw=root.querySelector(".swiper"),s=sw&&sw.swiper,pag=root.querySelector(".swiper-pagination");if(!s||!pag)return;
var st=pag.style;if(window.innerWidth<768){st.top="";st.bottom="";st.left="";st.right="";return;}
var slide=s.slides[s.activeIndex],card=slide&&slide.querySelector(".bde-div"),par=pag.offsetParent;if(!card||!par)return;
var c=off(card,par),inSlide=off(card,slide),swo=off(sw,par);if(!c)return;
var top=c.t+card.offsetHeight+16;
var left=(inSlide&&swo?inSlide.l+swo.l:c.l)+card.offsetWidth/2-pag.offsetWidth/2;
st.top=Math.round(top)+"px";st.bottom="auto";st.left=Math.round(left)+"px";st.right="auto";}
function hook(root,tries){var sw=root.querySelector(".swiper");if(!sw||!sw.swiper){if(tries<50)setTimeout(function(){hook(root,tries+1);},100);return;}
var s=sw.swiper,go=function(){place(root);};s.on("slideChange",go);s.on("resize",go);window.addEventListener("load",go);if(document.fonts&&document.fonts.ready)document.fonts.ready.then(go);
if(window.ResizeObserver){var ro=new ResizeObserver(go);Array.prototype.forEach.call(s.slides,function(sl){var cd=sl.querySelector(".bde-div");if(cd)ro.observe(cd);});}go();}
function start(){Array.prototype.forEach.call(document.querySelectorAll(".kdc-country-slider .custom-slider-v1"),function(root){hook(root,0);});}
if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",start);}else{start();}})();
JS;
        echo "<script id=\"kdc-slider-dots-position\">" . $js . "</script>\n";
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
