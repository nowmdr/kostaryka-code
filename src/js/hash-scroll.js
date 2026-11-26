/**
 * Links to a section on another page (/oferta/#na-wasz-sposob) must land on that section.
 *
 * GSAP ScrollTrigger (used by Dancepad animations) calls scrollTo(0, 0) while it refreshes on
 * page load, which undoes the browser's own jump to the #hash target (seen 2026-11-14 on /oferta/).
 * After load and after each ScrollTrigger refresh in the first seconds, scroll to the target again,
 * unless the visitor has already started scrolling on their own.
 */

const GIVE_UP_MS = 4000;
const HIDDEN_CLASS = 'bde-header-builder--sticky-scroll-hide';
const GAP_PX = 12;

function stickyHeader() {
  return document.querySelector('.bde-header-builder--sticky');
}

/** Space the visible sticky header takes at the top of the window (0 when there is none). */
function headerSpace() {
  const header = stickyHeader();
  if (!header) return 0;
  const offset = parseFloat(getComputedStyle(header).top) || 0; // fixed header: 16px desktop, 14px phone
  return header.offsetHeight + offset + GAP_PX;
}

function showHeader() {
  const header = stickyHeader();
  if (header) header.classList.remove(HIDDEN_CLASS);
}

export function initHashScroll() {
  const id = decodeURIComponent(window.location.hash.slice(1));
  if (!id) return;

  let userScrolled = false;
  const markUser = () => {
    userScrolled = true;
  };
  ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach((type) =>
    window.addEventListener(type, markUser, { once: true, passive: true }),
  );

  const started = performance.now();
  const jump = () => {
    if (userScrolled || performance.now() - started > GIVE_UP_MS) return;
    const target = document.getElementById(id);
    if (!target) return;
    const top = target.getBoundingClientRect().top + window.scrollY - headerSpace();
    window.scrollTo(0, Math.max(0, Math.round(top)));
    // The Breakdance header hides itself on every scroll down past 80 px; after the jump
    // show it again (the visitor's next scroll down hides it as usual).
    window.requestAnimationFrame(() => window.requestAnimationFrame(showHeader));
  };

  const afterLoad = () => {
    window.requestAnimationFrame(() => window.setTimeout(jump, 50));
    if (window.ScrollTrigger && typeof window.ScrollTrigger.addEventListener === 'function') {
      window.ScrollTrigger.addEventListener('refresh', () => window.setTimeout(jump, 0));
    }
  };

  if (document.readyState === 'complete') afterLoad();
  else window.addEventListener('load', afterLoad, { once: true });
}
