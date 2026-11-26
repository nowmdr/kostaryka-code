/**
 * Blog post photo lightbox (dist/post-lightbox.js, single blog posts only; see
 * includes/class-kdc-post-lightbox.php).
 *
 * Every Breakdance image with the class "kdc-post-img" opens the full, uncropped photo on click
 * (or Enter / Space). In the post the photos are cropped to 16:9 or 4:5, so this is the way to see
 * the whole picture. The lightbox shows the caption written under the photo in the post
 * (".kdc-post-caption" next to the image), a counter and arrows between all photos of the post.
 * Close: the X button, Esc, a click on the dark background. Arrows: buttons, ← →, swipe.
 */
import '../css/post-lightbox.css';

const SELECTOR = 'img.kdc-post-img';
const SWIPE_PX = 50;

/** Largest file of the image: the widest srcset entry, or the src. */
function fullSrc(img) {
  let best = img.getAttribute('src') || '';
  let bestW = 0;
  (img.getAttribute('srcset') || '').split(',').forEach((part) => {
    const [url, w] = part.trim().split(/\s+/);
    const width = parseInt(w, 10);
    if (url && width > bestW) {
      bestW = width;
      best = url;
    }
  });
  return best;
}

/** Caption written under the photo in the post (RichText with the class kdc-post-caption). */
function captionOf(img) {
  const next = img.nextElementSibling;
  return next && next.classList.contains('kdc-post-caption') ? next.textContent.trim() : '';
}

function button(cls, label, svgPath) {
  const b = document.createElement('button');
  b.type = 'button';
  b.className = `kdc-lb__btn ${cls}`;
  b.setAttribute('aria-label', label);
  b.innerHTML = `<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="${svgPath}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
  return b;
}

function init() {
  const images = Array.from(document.querySelectorAll(SELECTOR)).filter((img) => !img.src.startsWith('data:'));
  if (!images.length) return;

  const box = document.createElement('div');
  box.className = 'kdc-lb';
  box.hidden = true;
  box.setAttribute('role', 'dialog');
  box.setAttribute('aria-modal', 'true');
  box.setAttribute('aria-label', 'Zdjęcie w pełnym rozmiarze');

  const figure = document.createElement('figure');
  figure.className = 'kdc-lb__figure';
  const photo = document.createElement('img');
  photo.className = 'kdc-lb__img';
  photo.decoding = 'async';
  const caption = document.createElement('figcaption');
  caption.className = 'kdc-lb__caption';
  figure.append(photo, caption);

  const counter = document.createElement('div');
  counter.className = 'kdc-lb__counter';
  const closeBtn = button('kdc-lb__close', 'Zamknij', 'M6 6l12 12M18 6L6 18');
  const prevBtn = button('kdc-lb__prev', 'Poprzednie zdjęcie', 'M15 5l-7 7 7 7');
  const nextBtn = button('kdc-lb__next', 'Następne zdjęcie', 'M9 5l7 7-7 7');
  box.append(figure, counter, closeBtn, prevBtn, nextBtn);
  document.body.appendChild(box);

  let index = 0;
  let opener = null;
  const many = images.length > 1;
  prevBtn.hidden = !many;
  nextBtn.hidden = !many;
  counter.hidden = !many;

  function show(i) {
    index = (i + images.length) % images.length;
    const img = images[index];
    photo.src = fullSrc(img);
    photo.alt = img.alt || '';
    const text = captionOf(img);
    caption.textContent = text;
    caption.hidden = !text;
    counter.textContent = `${index + 1} / ${images.length}`;
    // Warm up the neighbours so the arrows feel instant.
    if (many) {
      [index + 1, index - 1].forEach((n) => {
        const pre = new Image();
        pre.src = fullSrc(images[(n + images.length) % images.length]);
      });
    }
  }

  function open(i) {
    opener = document.activeElement;
    show(i);
    box.hidden = false;
    document.documentElement.classList.add('kdc-lb-open');
    closeBtn.focus({ preventScroll: true });
  }

  function close() {
    box.hidden = true;
    photo.removeAttribute('src');
    document.documentElement.classList.remove('kdc-lb-open');
    if (opener && opener.focus) opener.focus({ preventScroll: true });
  }

  images.forEach((img, i) => {
    img.classList.add('kdc-lb-trigger');
    img.setAttribute('tabindex', '0');
    img.setAttribute('role', 'button');
    img.setAttribute('aria-label', `Powiększ zdjęcie${img.alt ? ': ' + img.alt : ''}`);
    img.addEventListener('click', () => open(i));
    img.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        open(i);
      }
    });
  });

  closeBtn.addEventListener('click', close);
  prevBtn.addEventListener('click', () => show(index - 1));
  nextBtn.addEventListener('click', () => show(index + 1));
  // A click on the dark background (not on the photo, caption or buttons) closes.
  box.addEventListener('click', (e) => {
    if (e.target === box || e.target === figure) close();
  });

  document.addEventListener('keydown', (e) => {
    if (box.hidden) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowLeft' && many) show(index - 1);
    else if (e.key === 'ArrowRight' && many) show(index + 1);
    else if (e.key === 'Tab') {
      // Keep the focus inside the lightbox.
      const focusable = [closeBtn, prevBtn, nextBtn].filter((b) => !b.hidden);
      const pos = focusable.indexOf(document.activeElement);
      e.preventDefault();
      const step = e.shiftKey ? -1 : 1;
      focusable[(pos + step + focusable.length) % focusable.length].focus();
    }
  });

  // Swipe left / right on touch screens.
  let startX = null;
  let startY = null;
  box.addEventListener('touchstart', (e) => {
    if (e.touches.length !== 1) return;
    startX = e.touches[0].clientX;
    startY = e.touches[0].clientY;
  }, { passive: true });
  box.addEventListener('touchend', (e) => {
    if (startX === null || !many) return;
    const dx = e.changedTouches[0].clientX - startX;
    const dy = e.changedTouches[0].clientY - startY;
    startX = null;
    if (Math.abs(dx) > SWIPE_PX && Math.abs(dx) > Math.abs(dy)) show(index + (dx < 0 ? 1 : -1));
  });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
