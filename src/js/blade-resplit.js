/**
 * Dancepad "Blade Reveal" text (data-split="lines") splits a paragraph into lines once, when it
 * starts. If the web font (Gilroy) arrives after that, or the window width changes, the stored lines
 * no longer fit: each line wraps again and the paragraph shows short broken lines
 * (seen 2026-11-14 on the home page, section "Kostaryka Dla Ciebie", at 390 px).
 *
 * Fix: after the fonts are ready and on every width change, run Dancepad's own init again
 * (global function dancepad_blade_reveal(): destroys the instances and splits anew).
 * On load it runs only when a line actually wraps, so the first animation is not replayed for nothing.
 */

const RESIZE_DEBOUNCE_MS = 300;

function rerun() {
  // dancepad_blade_reveal is a global const of Dancepad's classic script
  // eslint-disable-next-line no-undef
  if (typeof dancepad_blade_reveal !== 'function') return;
  try {
    // eslint-disable-next-line no-undef
    dancepad_blade_reveal();
  } catch (e) {
    /* leave the text as it is */
  }
}

/** True when a split line is taller than the shortest line of its paragraph (it wrapped). */
function hasWrappedLine() {
  return Array.from(document.querySelectorAll('.dan-blade-reveal[data-split="lines"]')).some((el) => {
    const heights = Array.from(el.querySelectorAll('.line')).map((line) => line.offsetHeight);
    if (heights.length < 1) return false;
    const min = Math.min(...heights.filter((h) => h > 0));
    return heights.some((h) => h > min * 1.5);
  });
}

export function initBladeResplit() {
  if (!document.querySelector('.dan-blade-reveal[data-split="lines"]')) return;

  const checkAfterFonts = () => {
    const fontsReady = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
    fontsReady.then(() => {
      window.setTimeout(() => {
        if (hasWrappedLine()) rerun();
      }, 100);
    });
  };

  if (document.readyState === 'complete') checkAfterFonts();
  else window.addEventListener('load', checkAfterFonts, { once: true });

  let lastWidth = window.innerWidth;
  let timer = null;
  window.addEventListener('resize', () => {
    if (window.innerWidth === lastWidth) return; // mobile address bar changes only the height
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
      lastWidth = window.innerWidth;
      rerun();
    }, RESIZE_DEBOUNCE_MS);
  });
}
