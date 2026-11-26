/**
 * Crop point ("Punkt kadrowania") control for the WordPress admin (dist/admin-focal.js; see
 * includes/class-kdc-focal.php).
 *
 * The control is a small preview of the photo. A click sets the point that tiles keep in view; the
 * dashed frame shows the part of the photo a 4:3 tile shows. The point is saved at once by AJAX
 * (attachment meta), not with the "Zaktualizuj" button.
 *
 * Where it appears:
 *  1. any <div class="kdc-focal" data-id="..."> (printed by PHP in the media library and in the media
 *     modal attachment details);
 *  2. the side panel of an ACF gallery field: the script adds such a div for the selected photo.
 */
import '../css/admin-focal.css';

const cfg = window.kdcFocal;
const TILE_RATIO = 4 / 3;
const MAX_PREVIEW_HEIGHT = 240; // px

const MESSAGES = {
  center: 'Środek zdjęcia (domyślnie)',
  point: (x, y) => `Punkt: ${x}% / ${y}%`,
  reset: 'Resetuj',
  hint: 'Kliknij miejsce, które ma być zawsze widoczne w kafelku.',
  error: 'Nie udało się zapisać punktu. Spróbuj ponownie.',
  loading: 'Ładowanie…'
};

function request(action, data) {
  const body = new FormData();
  body.append('action', action);
  body.append('nonce', cfg.nonce);
  Object.keys(data).forEach((key) => body.append(key, data[key]));
  return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body })
    .then((response) => response.json())
    .then((json) => {
      if (!json || !json.success) {
        throw new Error('request failed');
      }
      return json.data;
    });
}

function mount(root) {
  if (root.dataset.kdcInit) {
    return;
  }
  root.dataset.kdcInit = '1';
  const id = root.dataset.id;
  root.textContent = MESSAGES.loading;

  request('kdc_focal_get', { id })
    .then((data) => build(root, id, data))
    .catch(() => {
      root.textContent = MESSAGES.error;
    });
}

function build(root, id, data) {
  root.textContent = '';

  const stage = document.createElement('div');
  stage.className = 'kdc-focal__stage';
  const img = document.createElement('img');
  img.className = 'kdc-focal__img';
  img.alt = '';
  img.draggable = false;
  img.src = data.url;
  const frame = document.createElement('span');
  frame.className = 'kdc-focal__frame';
  const dot = document.createElement('span');
  dot.className = 'kdc-focal__dot';
  stage.append(img, frame, dot);

  const bar = document.createElement('div');
  bar.className = 'kdc-focal__bar';
  const value = document.createElement('span');
  value.className = 'kdc-focal__value';
  const reset = document.createElement('button');
  reset.type = 'button'; // never submit the post form
  reset.className = 'button-link kdc-focal__reset';
  reset.textContent = MESSAGES.reset;
  bar.append(value, reset);

  const hint = document.createElement('p');
  hint.className = 'kdc-focal__hint';
  hint.textContent = MESSAGES.hint;

  root.append(stage, bar, hint);

  // Keep the preview short so it fits the ACF side panel without scrolling: limit the width
  // so that the height stays at MAX_PREVIEW_HEIGHT or less (the frame maths needs the true ratio).
  if (data.width && data.height) {
    stage.style.maxWidth = `${Math.round((MAX_PREVIEW_HEIGHT * data.width) / data.height)}px`;
  }

  const ratio = data.width && data.height ? data.width / data.height : null;
  let point = data.x === null ? null : { x: data.x, y: data.y };

  function render() {
    const x = point ? point.x : 50;
    const y = point ? point.y : 50;
    dot.style.left = `${x}%`;
    dot.style.top = `${y}%`;
    dot.classList.toggle('is-default', !point);
    value.textContent = point ? MESSAGES.point(point.x, point.y) : MESSAGES.center;
    reset.hidden = !point;

    if (ratio) {
      // part of the photo a 4:3 tile shows (object-fit: cover, object-position x% y%)
      let w = 100;
      let h = 100;
      let left = 0;
      let top = 0;
      if (ratio > TILE_RATIO) {
        w = (TILE_RATIO / ratio) * 100;
        left = ((100 - w) * x) / 100;
      } else {
        h = ratio / TILE_RATIO * 100;
        top = ((100 - h) * y) / 100;
      }
      frame.style.cssText = `left:${left}%;top:${top}%;width:${w}%;height:${h}%`;
    }
  }

  function save(request_) {
    root.classList.add('is-saving');
    request_
      .then((result) => {
        point = result.x === null ? null : { x: result.x, y: result.y };
        render();
      })
      .catch(() => {
        value.textContent = MESSAGES.error;
      })
      .finally(() => root.classList.remove('is-saving'));
  }

  stage.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    const box = img.getBoundingClientRect();
    if (!box.width || !box.height) {
      return;
    }
    const x = Math.max(0, Math.min(100, ((event.clientX - box.left) / box.width) * 100));
    const y = Math.max(0, Math.min(100, ((event.clientY - box.top) / box.height) * 100));
    point = { x: Math.round(x * 10) / 10, y: Math.round(y * 10) / 10 };
    render(); // show at once; the saved value replaces it
    save(request('kdc_focal_set', { id, x: point.x, y: point.y }));
  });

  reset.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    save(request('kdc_focal_set', { id, reset: 1 }));
  });

  render();
}

/** ACF gallery side panel: add the control for the selected photo. */
function injectIntoAcfSidePanel() {
  document.querySelectorAll('.acf-gallery').forEach((gallery) => {
    const active = gallery.querySelector('.acf-gallery-attachment.active');
    const side = gallery.querySelector('.acf-gallery-side-data');
    if (!side) {
      return;
    }
    const existing = side.querySelector('.kdc-focal');
    if (!active || !active.dataset.id) {
      if (existing) {
        existing.remove();
      }
      return;
    }
    if (existing && existing.dataset.id === active.dataset.id) {
      return;
    }
    if (existing) {
      existing.remove();
    }
    const holder = document.createElement('div');
    holder.className = 'kdc-focal kdc-focal--acf';
    holder.dataset.id = active.dataset.id;
    const label = document.createElement('div');
    label.className = 'kdc-focal__label';
    label.textContent = 'Punkt kadrowania';
    side.prepend(label, holder);
  });
}

/**
 * ACF prints the control as the last row of the side panel, below the description field, where the
 * panel has to be scrolled to reach it. Move its row to the top of the panel.
 */
function hoistToTop(root) {
  const side = root.closest('.acf-gallery-side-data');
  // the control added by this script (not by PHP) is already the first element of the panel
  if (!side || root.dataset.kdcTop || root.classList.contains('kdc-focal--acf')) {
    return;
  }
  root.dataset.kdcTop = '1';
  let row = root;
  while (
    row.parentElement &&
    row.parentElement !== side &&
    !['TBODY', 'TABLE'].includes(row.parentElement.tagName)
  ) {
    row = row.parentElement;
  }
  if (row.parentElement && row.parentElement.firstElementChild !== row) {
    row.parentElement.prepend(row);
  }
  // the panel keeps its scroll position from the previous photo
  const scroller = side.closest('.acf-gallery-side-inner') || side.parentElement;
  if (scroller) {
    scroller.scrollTop = 0;
  }
}

function scan() {
  injectIntoAcfSidePanel();
  document.querySelectorAll('.kdc-focal:not([data-kdc-init])').forEach(mount);
  document.querySelectorAll('.acf-gallery-side-data .kdc-focal').forEach(hoistToTop);
  // a label left behind without its control (ACF replaced the panel content)
  document.querySelectorAll('.kdc-focal__label').forEach((label) => {
    if (!label.nextElementSibling || !label.nextElementSibling.classList.contains('kdc-focal')) {
      label.remove();
    }
  });
}

if (cfg) {
  let queued = false;
  const schedule = () => {
    if (queued) {
      return;
    }
    queued = true;
    requestAnimationFrame(() => {
      queued = false;
      scan();
    });
  };
  new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
  // class changes decide which photo is selected in an ACF gallery
  new MutationObserver(schedule).observe(document.body, {
    attributes: true,
    attributeFilter: ['class'],
    subtree: true
  });
  schedule();
}
