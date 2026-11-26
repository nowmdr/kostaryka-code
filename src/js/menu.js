/**
 * Site-wide UI bundle (dist/menu.js, every public page). Besides the menu it runs:
 * - initHashScroll() (hash-scroll.js): #section links land on the section;
 * - initBladeResplit() (blade-resplit.js): Dancepad line-split text is split again after font load and width changes.
 * The build must stay one IIFE: check that dist/menu.js starts with "(()=>" after each build.
 *
 * Desktop mega menu "Nasza oferta" (Breakdance header, AdvancedTabs with the class "custom-tabs",
 * option "open on hover"). Loaded on every public page (see includes/class-kdc-menu.php).
 *
 * 1. A click on a tab ("Kostaryka", "Panama", ...) opens the page of the tab's panel link
 *    (the "wszystkie" button inside the panel). Breakdance alone only switches the panel.
 *    Touch: the first tap opens the panel, a tap on the already open tab follows the link.
 * 2. The menu photo changes with the active tab. Photos come from "Ustawienia Globalne" → Menu
 *    (window.kdcMenuData.images, keyed by the link path). A tab without a photo shows the
 *    photo set in the Breakdance header.
 */
import '../css/menu.css';
import { initHashScroll } from './hash-scroll.js';
import { initBladeResplit } from './blade-resplit.js';

// Loaded as a classic script: keep every name out of the global scope.
(() => {
const REDUCED_MOTION = window.matchMedia('(prefers-reduced-motion: reduce)');
const FADE_MS = 160;

function panelOf(tab) {
  const id = tab.getAttribute('aria-controls');
  return id ? document.getElementById(id) : null;
}

/** Link of the tab: first link inside its panel. Returns an anchor or null. */
function linkOf(tab) {
  const panel = panelOf(tab);
  return panel ? panel.querySelector('a[href]') : null;
}

function pathOf(anchor) {
  try {
    return new URL(anchor.href, window.location.href).pathname;
  } catch (e) {
    return '';
  }
}

/** The menu photo: an image in the dropdown outside the tabs and post loops. */
function findMenuImage(dropdownContent) {
  const marked = dropdownContent.querySelector('.kdc-menu-image img, img.kdc-menu-image');
  if (marked) return marked;
  const imgs = Array.from(dropdownContent.querySelectorAll('img')).filter(
    (img) => !img.closest('.bde-advanced-tabs, .bde-post-loop'),
  );
  return imgs.length ? imgs[imgs.length - 1] : null;
}

function setupNavigation(tabList) {
  let touchTabWasActive = null;

  tabList.addEventListener(
    'pointerdown',
    (event) => {
      const tab = event.target.closest('.js-tab');
      touchTabWasActive =
        tab && event.pointerType !== 'mouse' ? tab.getAttribute('aria-selected') === 'true' : null;
    },
    true,
  );

  tabList.addEventListener('click', (event) => {
    const tab = event.target.closest('.js-tab');
    if (!tab) return;

    // Touch / pen: first tap opens the panel (Breakdance), the next tap follows the link
    if (touchTabWasActive === false) {
      touchTabWasActive = null;
      return;
    }
    touchTabWasActive = null;

    const link = linkOf(tab);
    if (!link) return;

    if (event.ctrlKey || event.metaKey || event.shiftKey) {
      window.open(link.href, '_blank', 'noopener');
      return;
    }
    window.location.assign(link.href);
  });

  // Middle click opens the page in a new tab, like a normal link
  tabList.addEventListener('auxclick', (event) => {
    if (event.button !== 1) return;
    const tab = event.target.closest('.js-tab');
    const link = tab && linkOf(tab);
    if (link) window.open(link.href, '_blank', 'noopener');
  });
}

function setupImages(tabList, dropdownContent, images) {
  const img = findMenuImage(dropdownContent);
  if (!img) return;

  if (!img.hasAttribute('alt')) img.setAttribute('alt', ''); // decorative photo
  img.classList.add('kdc-menu-photo');

  const original = {
    src: img.getAttribute('src'),
    srcset: img.getAttribute('srcset') || '',
  };
  const tabs = Array.from(tabList.querySelectorAll('.js-tab'));
  let currentSrc = original.src;
  let token = 0;

  const photoFor = (tab) => {
    const link = tab && linkOf(tab);
    const data = link ? images[pathOf(link)] : null;
    return data && data.src ? data : original;
  };

  const preload = () => {
    Object.values(images).forEach((data) => {
      const pre = new Image();
      pre.sizes = img.sizes || '';
      if (data.srcset) pre.srcset = data.srcset;
      pre.src = data.src;
    });
  };

  // The frame height follows the photo's ratio. Keep the ratio of the original photo, so a
  // photo of another shape does not make the menu jump (object-fit: cover crops it instead).
  const lockRatio = () => {
    if (img.dataset.kdcRatioLocked || !img.naturalWidth || !img.naturalHeight) return;
    img.style.aspectRatio = `${img.naturalWidth} / ${img.naturalHeight}`;
    img.style.height = 'auto';
    img.dataset.kdcRatioLocked = '1';
  };

  const show = async (photo) => {
    if (photo.src === currentSrc) return;
    lockRatio();
    currentSrc = photo.src;
    const myToken = ++token;

    const pre = new Image();
    pre.sizes = img.sizes || '';
    if (photo.srcset) pre.srcset = photo.srcset;
    pre.src = photo.src;
    try {
      await pre.decode();
    } catch (e) {
      /* show it anyway */
    }
    if (myToken !== token) return;

    const swap = () => {
      if (photo.srcset) img.setAttribute('srcset', photo.srcset);
      else img.removeAttribute('srcset');
      img.setAttribute('src', photo.src);
    };

    if (REDUCED_MOTION.matches) {
      swap();
      return;
    }
    img.classList.add('kdc-menu-photo--hidden');
    window.setTimeout(() => {
      if (myToken !== token) return;
      swap();
      img.classList.remove('kdc-menu-photo--hidden');
    }, FADE_MS);
  };

  const sync = () => {
    const active = tabs.find((tab) => tab.getAttribute('aria-selected') === 'true');
    show(photoFor(active));
  };

  new MutationObserver(sync).observe(tabList, {
    attributes: true,
    attributeFilter: ['aria-selected'],
    subtree: true,
  });

  // Preload the photos the first time the menu is opened, not on page load
  const dropdown = dropdownContent.closest('.breakdance-dropdown');
  if (dropdown) {
    const once = () => {
      preload();
      dropdown.removeEventListener('mouseenter', once);
      dropdown.removeEventListener('focusin', once);
    };
    dropdown.addEventListener('mouseenter', once);
    dropdown.addEventListener('focusin', once);
  }
}

function init() {
  initHashScroll();
  initBladeResplit();
  const images = (window.kdcMenuData && window.kdcMenuData.images) || {};

  document
    .querySelectorAll('.breakdance-dropdown-custom-content .custom-tabs .js-tablist')
    .forEach((tabList) => {
      const dropdownContent = tabList.closest('.breakdance-dropdown-custom-content');
      setupNavigation(tabList);
      setupImages(tabList, dropdownContent, images);
    });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
})();
