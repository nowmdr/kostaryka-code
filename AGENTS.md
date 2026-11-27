# Kostaryka Code — plugin context and development history

When this repository is nested in the Kostaryka project, also read [`../AGENTS.md`](../AGENTS.md) for shared project rules.

## 📋 СОДЕРЖАНИЕ
1. [Обзор проекта](#обзор-проекта)
2. [Исходная задача](#исходная-задача)
3. [Технический стек](#технический-стек)
4. [Процесс разработки](#процесс-разработки)
5. [Архитектура решения](#архитектура-решения)
6. [Проблемы и решения](#проблемы-и-решения)
7. [Текущее состояние](#текущее-состояние)
8. [Дальнейшее развитие](#дальнейшее-развитие)

---

## 📖 ОБЗОР ПРОЕКТА

### Назначение плагина
**Kostaryka Trip Map** - это WordPress плагин для кастомизации сайта, построенного на Breakdance builder. Основная функциональность - интерактивная карта локаций для Custom Post Type "Wyprawy" (Путешествия).

### Важно понимать
Этот плагин создан НЕ только для функциональности карты. Он служит **универсальной базой для всех будущих кастомизаций** сайта, которые требуют JavaScript, PHP или AJAX функциональности.



**ПРОБЛЕМА:** В Breakdance `%%ID%%` в data-атрибутах не работал корректно.

**РЕШЕНИЕ:** Извлекать ID из URL соседней ссылки через REST API:

**Почему это надежно:**
- URL поста всегда корректный
- REST API - стандарт WordPress
- Не зависит от Breakdance динамических данных
- Работает всегда, даже если структура HTML изменится

---

## 🗺️ ФИЧА: Описание дня маршрута (`trip_description`) в модалке Breakdance

**Дата:** 2026-06-09
**Страница:** single Wyprawy (CPT `oferta`, `body.single-oferta`)
**Файлы:** [`src/js/tripDescriptionModal.js`](src/js/tripDescriptionModal.js), регистрация в [`src/js/main.js`](src/js/main.js). PHP не менялся.

### Назначение
На странице путешествия есть ACF-репитер **`trip_list`** — дни маршрута (поля `trip_day / trip_title / trip_image / trip_description`). У каждой строки есть кнопка «Opis Wyprawy» (показывается условно, может отсутствовать). По клику открывается **одна общая** модалка Breakdance, в которую нужно подставить `trip_description` именно того дня, чья кнопка нажата.

### Ключевое решение: DOM, а не AJAX
В отличие от карты (`get_trip_locations` через AJAX), здесь `trip_description` **уже отрендерен на странице** (в скрытом rich-text блоке). Поэтому серверный запрос не нужен — JS просто копирует готовый HTML описания в контейнер модалки. По форме поток тот же, что у карты (клик → определяем источник → инжектим в контейнер по `id`), но без раунд-трипа на сервер. **AJAX-экшен и PHP не добавлялись.**

### Контракт с Breakdance (настраивается в билдере)
Связь «кнопка → описание» строится по **общему ключу = заголовку дня `trip_title`** (Breakdance `%%ID%%` ненадёжен, поэтому используем явные data-атрибуты):

| Что | Атрибут / id | Пример |
|-----|--------------|--------|
| Кнопка дня (`<button>`) | `data-trip-desc-trigger="<key>"` | `data-trip-desc-trigger="Bienvenido a Costa Rica"` |
| Источник текста (rich-text блок) | `data-trip-desc-source="<key>"` | тот же ключ |
| Контейнер в модалке | `id="trip-desc-modal-content"` | — |

> Внутри `<button>` лежит `<a data-action="popup" popupId:1099>` — **сам Breakdance** открывает модалку. JS только наполняет контейнер.

### Как работает JS ([`tripDescriptionModal.js`](src/js/tripDescriptionModal.js))
1. Гейт по `body.single-oferta` (иначе выход).
2. Делегирование клика на `document`: `e.target.closest('[data-trip-desc-trigger]')` — клик по вложенному `<a>`/svg/`.__title` корректно поднимается до кнопки. Если кнопки нет (условный показ) — делегация просто ничего не делает, без ошибок.
3. **Не вызываем** `preventDefault()` / `stopPropagation()` — чтобы не мешать Breakdance открыть попап.
4. Источник ищем **по значению атрибута** (перебор `[data-trip-desc-source]` + сравнение `getAttribute`), а не строковым CSS-селектором — ключ это произвольный заголовок с пробелами/кавычками.
5. `target.innerHTML = source.innerHTML` — переносим WYSIWYG как есть.
6. Логи через `debugLog(...)` (видно при `?debug_trip_map=1`).

### Ограничения
- Ключ `trip_title` должен быть **уникален** в пределах страницы — при дублях берётся первое совпадение. Если заголовки могут повторяться — переходить на индекс/уникальный ключ.

### Пересборка
После правок в `src/js/` обязательно `npm run build` (Vite) — перегенерит `dist/main.js`, который подключает WordPress. Без билда правки на сайт не попадут.

---

## 📨 ФИЧА: Контактная форма на single Wyprawy — мультиэкземпляр, модалка, адаптив сабмита

**Дата:** 2026-06-10
**Страница:** single Wyprawy (CPT `oferta`, `body.single-oferta`); п.3 затрагивает и страницу `/kontakt/`
**Файлы:** [`kostaryka-trip-map.php`](kostaryka-trip-map.php) (рендер шорткодов), [`src/css/contact-form.css`](src/css/contact-form.css), [`src/css/kontakt-form.css`](src/css/kontakt-form.css). JS **не менялся** — формы инициализирует существующий [`initContactForm()`](src/js/contactForm.js).

> **Superseded 2026-11-10:** the statement "JS was not changed" no longer holds. The forms now post to a PHP backend; see "FEATURE: Contact forms backend" at the end of this file.

### Назначение
По дизайну форму-шорткод нужно размещать **в двух секциях** одной страницы (вверху и внизу), а при определённых условиях/устройствах — ещё и в **модалке Breakdance** (с чуть другим оформлением шапки). Плюс на тач-ширинах кнопка отправки должна вести себя иначе.

### 1. Несколько форм на странице без конфликта (атрибут `key`)
**Проблема:** `render_contact_form()` строил все `id` из ID поста (`trip-contact-form-<postID>`), одинакового для обоих шорткодов → дубли `id` и целей `<label for>`. Клик по label/чекбоксу нижней формы срабатывал на верхней, фокус «прыгал».

**Решение:** у `[trip_contact_form]` появился необязательный атрибут-модификатор `key` + авто-счётчик как fallback (значение прогоняется через `sanitize_title()`):

| Использование | Итоговый префикс id |
|---------------|---------------------|
| `[trip_contact_form key="top"]` | `trip-contact-form-<postID>-top` |
| `[trip_contact_form]` (без key) | `trip-contact-form-<postID>-1`, `-2`, … (статический `$instance`) |

**Ключи на одной странице должны различаться** (одинаковый key = снова дубль). Тот же приём давно был у `[contact_form]` (`render_kontakt_form`, `static $instance`) — в trip-форму его просто не добавили.

### 2. Вариант для модалки (`[trip_contact_form_modal]`)
Те же поля и данные (дата, имя, e-mail, сообщение, согласие + цена/срок/инфо из ACF) и **та же белая кнопка отправки**; отличается только оформление шапки (заголовок поездки в белой карточке + разделители) — по [Figma 7664:13354](https://www.figma.com/design/DXodhSuo6CvglVljU4s99p/Kostaryka-Dla-Ciebie?node-id=7664-13354&m=dev).

**Ключевое решение:** один и тот же BEM-блок `.trip-contact-form` + CSS-модификатор `.trip-contact-form--modal`, а не отдельный блок. Поэтому **JS не дублируется** — `initContactForm()` ловит форму по классу автоматически.

| Что | Реализация |
|-----|-----------|
| Шорткод | `[trip_contact_form_modal key="modal"]` — вставляется в попап Breakdance |
| PHP | общий приватный хелпер `render_trip_contact_form_html($atts, $variant)`; публичные `render_contact_form` (`inline`) и `render_contact_form_modal` (`modal`) делегируют ему. Вывод варианта `inline` **не изменился** |
| Отличия `modal` | класс `--modal` на обёртке; шапка-карточка рендерится **всегда** (ради заголовка `<p class="trip-contact-form__title">`) |
| CSS | блок `.trip-contact-form--modal …` в `contact-form.css`; значения переиспользуют **уже существующие в файле** (CSS-переменных в проекте нет, `font-family` наследуется из темы) |

> Кнопку-триггер и условия показа модалки (разрешение/устройство) настраивает сам Breakdance; попап он открывает сам.

### 3. Адаптив кнопки отправки (< 1119px)
Во **всех** формах (`.trip-contact-form__submit` и `.kontakt-form__submit`) на тач-ширинах:
- кнопка **на всю ширину** (`width:100%` + `flex:1` на тексте + центрирование);
- **выключен hover-эффект** (сдвиг стрелки + морфинг скруглений) — возвращается resting-состояние.

Сделано блоком `@media (max-width: 1118.98px)` в конце `contact-form.css` и `kontakt-form.css` — переопределяются только те свойства, что меняет hover. На ≥1119px поведение прежнее.

### Пересборка
Правки в `src/css/` бандлятся в `dist/main.css` через импорт в [`main.js`](src/js/main.js) → нужен `npm run build` (Vite). Изменения только в `kostaryka-trip-map.php` сборки **не** требуют.

---

## 🗺️ FEATURE: Locations map modal (`popupManager.js`)

**Date:** 2026-11-10
**Pages:** single Wyprawy (`body.single-oferta`) and trip cards with `.trip-preview-btn` (the V1 handler runs on every page, for example `/oferta/` and the homepage)
**Status:** accepted by the user on 2026-11-10
**Files:** [`src/js/popupManager.js`](src/js/popupManager.js) (triggers, open flow), [`src/js/loader.js`](src/js/loader.js) (loader card), [`src/js/map.js`](src/js/map.js) (Leaflet map, marker popups), [`src/js/locations-list.js`](src/js/locations-list.js) (location cards), [`src/css/loader.css`](src/css/loader.css), [`src/css/map-modal.css`](src/css/map-modal.css) (imported last in `main.js`), [`kostaryka-trip-map.php`](kostaryka-trip-map.php) (`asset_version()`). Breakdance popup setup and deploy notes: root repo `docs/project/map-modal.md`.

### Triggers
Both triggers open the same Breakdance popup, `MAP_POPUP_ID = 399`:

| Trigger | Element class | Button label | Where |
|---------|---------------|--------------|-------|
| V1 | `.trip-preview-btn` | "Szybki podgląd" | trip cards |
| V2 | `.single-trip-gallery__preview-btn` | "Zobacz na mapie" | single trip page; the handler is attached only on `body.single-oferta` |

V1 gets the trip ID from the card's link (slug, then REST lookup). V2 reads it from the `body.postid-…` class.

### Open flow
1. A capture-phase click listener calls `preventDefault()`. It calls `stopPropagation()` only when `window.breakdancePopupInstances[399]` exists. Without it, Breakdance keeps the click.
2. The plugin loader appears. Its overlay is `#000000BF`, the same colour as the popup overlay, so the dimming does not jump when the popup opens. The card is white with a spinner in the palette accent colour. A click on the overlay or the Escape key cancels the load.
3. The trip ID, Leaflet and the locations load while the popup is still closed.
4. The loader stays for at least 900 ms (`MIN_LOADER_MS`).
5. The loader card fades out in 180 ms (`LEAVE_MS`). Then `popup.open()` runs (Breakdance's own entrance animation) and the loader is hidden in the same tick. The hide runs in `finally`, so the loader never stays on screen, even if `open()` throws.
6. Leaflet `invalidateSize()` runs on the next animation frame and again after 350 ms.

Each load has a token. A cancel or a new click makes an older load stop without touching the modal. Errors replace the list and the map area with a message (`showError`).

### Map, list and CSS
- Clicking a location card opens its marker popup (name and photo) on the map. This is intended.
- Location photos use a fixed ratio with `object-fit: cover`: 4:3 on desktop; at `max-width: 1119px` 8:5, and the cards are `min(17rem, 78vw)` wide.
- Marker popup: `min(200px, 60vw)` wide, 4:3 photo, `keepInView` pans the map so the popup stays inside it.
- At `max-width: 1119px` the close button gets `--closeButtonOutsideOffset: 36px` and `translate(-125%, -50px)`, with `z-index: 1100`. The map container has `isolation: isolate`, so the Leaflet panes (z-index 400–1000) cannot cover it.
- Image URLs and names go through `escapeHtml` in the list and in the marker popup.
- The list's click listener is a named function, so re-rendering does not add a second copy.
- Loader classes are scoped under `.trip-map-loader`.
- `map-modal.css` selectors use `.bde-popup-399-100`, so they depend on the popup ID as well.

### Build and cache
- `asset_version()` appends the plugin version and the `filemtime` of `dist/main.css` and `dist/main.js` to the enqueue URLs. Before, the fixed `?ver=2.0.0` let browsers keep old files.
- `main.js` imports `map-modal.css` last, after the Leaflet CSS, so its rules win.
- Build with `npm run build`. Upload: see root `docs/project/site-environment.md` → "Plugin deployment".

---

## 📨 FEATURE: Contact forms backend (`class-kdc-forms.php`)

**Date:** 2026-11-10
**Pages:** single Wyprawy (`body.single-oferta`: both trip forms and the modal form) and `/kontakt/` (`[contact_form]`)
**Status:** on the test server since 2026-11-10 (zip upload; plugin class, ACF group and real submissions checked; mail delivery not confirmed). The Turnstile change of 2026-11-10 (`appearance: 'interaction-only'`) is deployed, checked in headless Chrome only. The change of 2026-11-11 (challenge starts on submit) is built and deployed (`dist/main.js` 170341 bytes, checked read-only). No test submissions and no test mails until the migration (decision 2026-11-11).
**Files:** [`includes/class-kdc-forms.php`](includes/class-kdc-forms.php) (new, class `Kostaryka_Forms`, loaded from [`kostaryka-trip-map.php`](kostaryka-trip-map.php)), [`src/js/formApi.js`](src/js/formApi.js) (new), [`src/js/contactForm.js`](src/js/contactForm.js), [`src/js/kontaktForm.js`](src/js/kontaktForm.js), [`src/css/contact-form.css`](src/css/contact-form.css). Settings, deploy order and tests: root `docs/project/forms.md`.

Before this feature both front-end forms only validated the input and then faked success (`setTimeout`, `console.log`). There was no PHP handler, no e-mail and no captcha.

### Endpoints
- AJAX actions `kdc_trip_form` and `kdc_contact_form`, registered for logged-in and logged-out users (`wp_ajax_` and `wp_ajax_nopriv_`).
- `formApi.js` sends a FormData POST to admin-ajax.

### Request flow (PHP)
1. Honeypot field `kdc_website`: a bot that fills it gets a fake success and nothing is sent.
2. Rate limit: 5 requests per 10 minutes per IP, stored in the transient `kdc_form_rl_<md5(ip)>`.
3. Validation and sanitising: name 2–120 characters, valid e-mail, message 5–5000 characters, consent required. The post ID and title come from the server, not from the visitor. A trip date must be in the trip's `trip_available_dates`, and the "no date" switch is enforced on the server too.
4. Cloudflare Turnstile `siteverify`, only when both keys are set. The check fails closed.
5. `wp_mail()` with plain text and `Reply-To` set to the visitor. Subjects: `[Kostaryka] Zapytanie o wyprawę: <title>` (trip form) and `[Kostaryka] Wiadomość z formularza kontaktowego` (contact form). The consent timestamp is in the body; the IP address is not.

### Responses
| HTTP status | Meaning |
|-------------|---------|
| 422 | Validation error, with a message per field. A missing Turnstile token also returns 422, with code `captcha` |
| 429 | Rate limit reached |
| 503 | Turnstile check could not be completed |
| 500 | Mail could not be sent |

### Settings read by the code
- ACF group `group_kdc_forms` on the options page `global-settings` ("Ustawienia Globalne"). Field names and their meaning: root `docs/project/forms.md`.
- Constants `KDC_TURNSTILE_SITE_KEY` and `KDC_TURNSTILE_SECRET_KEY` (wp-config.php) override the ACF fields. No key is stored in the repository.

### Front end
- `formApi.js`: `postForm()` (admin-ajax POST), `requestTurnstileToken()` (renders the widget and waits for the token), `resetTurnstile()` (single-use token), `setFieldError()`.
- Turnstile flow on submit (`contactForm.js`, `kontaktForm.js`):
  1. Client-side validation fails: nothing is rendered, no widget.
  2. Validation passes: `requestTurnstileToken()` renders the widget (`interaction-only`), waits up to 10 s for `api.js` and up to 60 s for the token.
  3. The checkbox appears above the submit button only when Cloudflare asks (class `is-interactive`, 16px gap), and `captchaConfirm` is shown.
  4. Check failed or timed out: `captchaFailed` is shown and the widget is removed.
  5. Token received: `postForm()` posts the form. Afterwards the widget is removed after a success, a captcha error or a server error (no field errors); it is kept after a field-validation error.
- `contactForm.js` and `kontaktForm.js` use `formApi.js`. No `console.log` of personal data, a double-submit guard, and a network error message.
- Config object `window.kdcForms` (ajaxUrl, Turnstile site key, Polish messages), localised in `do_enqueue_scripts()`.
- Turnstile `api.js?render=explicit` is enqueued only on single oferta and `/kontakt/`, and only when both keys are set.
- CSS in `contact-form.css`: `.kdc-hp` (honeypot field), `.kdc-turnstile`, and `.kdc-turnstile.is-interactive` (16px gap above the submit button).
- Turnstile widget appearance: `interaction-only`. Nothing is rendered before submit; when Cloudflare needs an interaction, the checkbox is shown. The class `is-interactive` is set by the `before-interactive-callback` / `after-interactive-callback` options. Details and history: root `docs/project/forms.md`, section "Turnstile widget (current design)".

### Messages (`kdcForms.messages`, from `enqueue_front()`)
- `captchaConfirm`: "Potwierdź, że nie jesteś robotem, aby wysłać wiadomość."
- `captchaFailed`: "Nie udało się zweryfikować zabezpieczenia. Odśwież stronę i spróbuj ponownie."
- Other keys: `success`, `error`, `network`, `fixFields`, `required`.
- `captchaConfirm` and `captchaFailed` replace the former `captchaWait`.

### Decisions
- The nonce that the shortcodes print is **not** checked. The forms are anonymous, and cached pages can hold stale nonces. Protection: honeypot, rate limit and Turnstile.
- Submissions are not stored in the database; they are only e-mailed.
- No test submissions and no test mails until the migration (user decision, 2026-11-11). See root `docs/project/forms.md`, section "Mail delivery".

### Build and deploy
- `npm run build` sizes: `dist/main.js` 169429 bytes (first upload, 2026-11-10); 169594 bytes with `dist/main.css` 27610 bytes (interaction-only build, deployed 2026-11-10); 170341 bytes with `dist/main.css` 27610 bytes (build of 2026-11-11, deployed the same day; CSS unchanged). `dist/` is git-ignored.
- Deploy: one zip through the WordPress dashboard ("Replace current with uploaded"). The zip contains the folder `kostaryka-code` with `dist/` and `includes/`, and must not contain `node_modules` or `.git`. PHP and JS arrive together, so no upload order applies. Steps and test results: root `docs/project/forms.md`.
- `asset_version()` appends the file modification time to the `dist` URLs, so the URLs change when the files change.

### Not tested yet
Mail delivery (not confirmed: a real submission on 2026-11-11 returned success, but no mail arrived), the widget on the inline desktop-width form (the 2026-11-11 test was in the popup form, device not specified), the 429 response, the switch-off no-date case, the Reply-To header, and the ACF tabs (only the group registration was checked). Verified on 2026-11-11 in a desktop browser: Turnstile solve and success path. See root `docs/project/forms.md`, section "Test results (user, real browser, 2026-11-11)".

---

## 🎨 Kontakt form UI review (`/kontakt/`)

**Date:** 2026-11-11
**Files:** [`src/css/kontakt-form.css`](src/css/kontakt-form.css), [`src/js/kontaktForm.js`](src/js/kontaktForm.js), [`kostaryka-trip-map.php`](kostaryka-trip-map.php) (`render_kontakt_form`). Page-level changes (Breakdance post 680): root `docs/design/design-map.md`, section "Kontakt".
**Status:** built with `npm run build` and uploaded by the user on 2026-11-11 ("seems to work", no detailed test reported).

- Submit button: height 50px (`line-height: 1.375`, `align-items: stretch`); the hover effect is limited to `@media (hover: hover)` so it does not stick after a tap on iPad.
- Busy state: `setSending()` in `kontaktForm.js` disables the button, shows "Wysyłanie…" (`kdcForms.messages.sending`, fallback in JS) and sets `aria-busy`.
- Colours: local custom properties `--kf-*` on `.kontakt-form`. Brand colours use the Breakdance palette variables with the old hex as fallback; border, muted, error and success have no palette entry and stay as hex values.
- `autocomplete="name"` and `autocomplete="email"` on the two inputs (Chrome issue "element doesn't have an autocomplete attribute").
- Not changed: validation, Turnstile flow and the backend ([`includes/class-kdc-forms.php`](includes/class-kdc-forms.php)).

---

## 🍪 FEATURE: Cookie consent (`class-kdc-consent.php`, `consent.js`)

**Date:** 2026-11-11
**Pages:** every public page (not only where `main.js` loads)
**Status:** the user confirmed on the test server that the banner works. The editable banner texts were added afterwards and are not checked on the server yet.
**Files:** [`includes/class-kdc-consent.php`](includes/class-kdc-consent.php) (class `Kostaryka_Consent`, loaded from [`kostaryka-trip-map.php`](kostaryka-trip-map.php)), [`src/js/consent.js`](src/js/consent.js), [`src/css/consent.css`](src/css/consent.css), second Vite entry `consent` in [`vite.config.js`](vite.config.js) (output `dist/consent.js`, `dist/consent.css`). Full description, settings and tests: root `docs/project/cookie-consent.md`.

- Google Analytics 4 loads only after "Akceptuję". The choice is kept in the cookie `kdc_consent` for 180 days. Withdrawal deletes the `_ga*` cookies and reloads the page.
- ACF group "Cookies i analityka" on the options page "Ustawienia Globalne": GA measurement ID (or constant `KDC_GA_MEASUREMENT_ID`), the switch "show the banner without an ID" (not saved = on, temporary), banner title and banner text (empty = default text).
- Reopen link: `<a href="#cookie-settings">` (in the Breakdance footer) or the shortcode `[kdc_cookie_settings]`.
- **Rule for every standalone entry in this plugin: wrap the module body in an IIFE.** The built files are classic scripts that share one global scope with `dist/main.js`; unwrapped minified names (`t`, `e`) clash and the script silently stops ("Identifier 't' has already been declared"). This happened on the first upload.
- The banner has `z-index: 1000`, under the Breakdance popups (1050, mobile menu) and the lightbox (1100). A higher value covers the modal mobile menu and blocks its buttons. A saved "yes" without the flag `g` (given before a GA ID existed) is ignored once an ID is set.
- Build: `npm run build`; the zip needs `dist/consent.js` and `dist/consent.css` as well as `includes/`.
- **2.5.0 (2026-11-26, go-live):** one consent also covers PixelYourSite (GA4 + Meta Pixel, set in its own settings) and a Google Tag Manager container. PixelYourSite is held back through its GDPR API: filters `pys_disable_by_gdpr` and `pys_disable_all_cookie` return true until the `kdc_consent` cookie holds a "yes" (`Kostaryka_Consent::has_consent()`); PixelYourSite's "GDPR AJAX" option must be on (cache-safe ajax check `pys_get_gdpr_filters_values`). After "Akceptuję" `consent.js` calls `window.pys.Utils.loadPixels()` and loads GTM (`kdc_gtm_id` / `KDC_GTM_ID`, no noscript iframe). The cookie flag `g` now means "a tracker existed" (GA, GTM or PixelYourSite). `window.kdcConsent.trackLead(form)` sends `Lead` (Meta), `generate_lead` (GA) and `kdc_lead` (dataLayer) after a successful form, only with consent; called from `contactForm.js` (`trip` / `trip_popup`) and `kontaktForm.js` (`contact`). Withdrawal also deletes `_fbp`, `_fbc`, `_gcl_*`, `pys*`, `pbid`, `last_pys*`. Default banner text names Google and Meta.
- **2.5.1 (2026-11-26, page cache):** the live site caches pages with FlyingPress. `pys_block()` now returns "disabled" for every page render and checks the `kdc_consent` cookie only in per-visitor requests (`wp_doing_ajax()` admin-ajax: PixelYourSite's GDPR check; REST: `pys/v1/dynamic-options`). The cached HTML is therefore the same "no consent" page for everyone; PixelYourSite loads the pixels after its AJAX check says yes.


---

## 🖱️ FEATURE: Global scrollbar (`scrollbar.css`)

**Date:** 2026-11-11
**Pages:** every public page
**Status:** uploaded to the test server and reviewed read-only on 2026-11-11 (computed styles, 15 pages at 4 widths, no regressions). The look is not yet checked by eye on a real desktop browser. Full description, review and limits: root `docs/project/scrollbar.md`.
**Files:** [`src/css/scrollbar.css`](src/css/scrollbar.css), [`src/js/scrollbar.js`](src/js/scrollbar.js) (CSS-only entry), third Vite entry `scrollbar` in [`vite.config.js`](vite.config.js) (output `dist/scrollbar.css`; `dist/scrollbar.js` is not loaded), `enqueue_global_styles()` in [`kostaryka-trip-map.php`](kostaryka-trip-map.php).

- Applies only to devices with a mouse: `(hover: hover) and (pointer: fine) and (forced-colors: none)`. Phones and tablets keep their native overlay scrollbars.
- `html { scrollbar-gutter: stable }` reserves the space, so `html.breakdance-noscroll` (set while a popup is open) does not shift the page.
- Chrome, Edge, Safari: `::-webkit-scrollbar*` (10px bar, 6px thumb, palette colours). Firefox: `scrollbar-width` and `scrollbar-color` under `@supports (-moz-appearance: none)`. Do not set the standard properties globally: Chrome 121+ would then ignore `::-webkit-scrollbar` and the existing hidden scrollbars (Breakdance tabs list) would reappear.
- Pure CSS on purpose: no JS scroll container, so sticky, ScrollTrigger and anchors stay untouched.
- Build: `npm run build`; the zip needs `dist/scrollbar.css`.

---

## 🎯 FEATURE: Crop point per photo (`class-kdc-focal.php`, `admin-focal.js`)

**Date:** 2026-11-16 (plugin 2.2.0)
**Status:** built, not uploaded yet. Project notes and test steps: root `docs/project/gallery-focal-point.md`.
**Files:** [`includes/class-kdc-focal.php`](includes/class-kdc-focal.php) (class `Kostaryka_Focal`), [`src/js/admin-focal.js`](src/js/admin-focal.js), [`src/css/admin-focal.css`](src/css/admin-focal.css), Vite entry `admin-focal` (wrapped in an IIFE, see `IIFE_ENTRIES` in `vite.config.js`).

- Storage: attachment meta `_kdc_focal_x`, `_kdc_focal_y` (percent). No meta = centre.
- Admin: the control "Punkt kadrowania" (preview, click, 4:3 frame, reset) in the media library, the media modal and the ACF gallery side panel. AJAX actions `kdc_focal_get` and `kdc_focal_set` (nonce `kdc_focal`, capability `edit_post` on the attachment). The point is saved at once.
- Front end: on single `oferta` the plugin prints `<style id="kdc-focal">` with `object-position` rules for the photos of the trip gallery (ACF field key `field_698b550b3052d`). Selectors match the file name in `img[src]` and `a[href]` of `.ee-gallery-item`. Lightbox untouched.
- Build: `npm run build`; the zip needs `dist/admin-focal.js`, `dist/admin-focal.css` and `includes/class-kdc-focal.php`.

---

## 📱 FEATURE: Lighter photos on phones (`class-kdc-images.php`)

**Date:** 2026-11-26 (plugin 2.6.0)
**Files:** [`includes/class-kdc-images.php`](includes/class-kdc-images.php) (class `Kostaryka_Images`), loaded from [`kostaryka-trip-map.php`](kostaryka-trip-map.php). PHP only, no build.

- Runs on the final HTML that FlyingPress caches (filter `flying_press_optimization:after`); pages that FlyingPress does not optimise are untouched.
- Breakdance's `sizes="(max-width: Npx) 100vw, Npx"` (and FlyingPress preload `imagesizes`) gets the rule `(max-width: 767px) 50vw, ` in front: a 3x phone picks the ~768 px file instead of 1536 px (about 2x density).
- FlyingPress writes `sizes="auto"` without a fallback on lazy images; browsers without `sizes=auto` support (Safari, every browser on iPhone) took the largest file. They now get `auto, (max-width: 767px) 50vw, 100vw`.
- Checked on the cached HTML before release: home 39 attributes changed, `/oferta/panama/` 68; a second pass changes nothing.
- **2.6.1:** in the phone copy of the FlyingPress cache (`cache_mobile` on; built with an iPhone user agent, so `wp_is_mobile()` is true) a bare `sizes="auto"` becomes `(max-width: 767px) 50vw, 100vw` without `auto`: WebKit supports `sizes=auto` and took ~3x the shown width (1152–1536 px files) on a 3x iPhone; now ~2x (768 px). The desktop copy keeps `auto` with the fallback.
- **2.7.1:** `smaller_fallback_src()` (priority 40, after the WebP rewrite): Breakdance image elements print `src` = the full original next to `srcset`; imagesLoaded 4 (Breakdance sliders/galleries) downloads `src` to check each image, so every such photo was downloaded twice (right size + full original, 300–600 KB). When `src` is the widest `srcset` candidate it now points to the smallest candidate ≥ 768 px. Dry run on cached phone HTML: `/oferta/panama/` 14 images, `/co-zobaczyc-w-kostaryce/` 17, home 1; second pass changes nothing.
- **2.7.2:** `print_lazy_guard()` (`wp_head` priority 1, inline `<script id="kdc-lazy-guard">`): Breakdance entrance animations (`plugin/animations/entrance/js/entrance.js`) call `imagesLoaded(document.body)` to refresh ScrollTrigger; imagesLoaded downloads every image through a proxy `Image()` and ignores `loading="lazy"`, so all slider and gallery photos were downloaded at start (Chrome phone, no scrolling: home 46 images / 4.2 MB, `/oferta/panama/` 60 / 4.8 MB). The guard wraps the global `imagesLoaded` when the library defines it: a call on `body`/`html` gets only non-lazy or already loaded images; lazy images without width/height refresh ScrollTrigger (debounced) when they load. Calls on other elements are unchanged. Measured in Chrome (phone, clean profile): home 14 images / 715 KB before scrolling, 23 / 1.6 MB after scrolling to the end; Panama 14 / 0.95 MB and 38 / 2.7 MB. Slider slides load one ahead while swiping (native lazy loading). Off switch: `KDC_LAZY_GUARD_DISABLE`.
- **2.7.3:** `print_slider_preload()` (`wp_head` priority 2, `<script id="kdc-slider-preload">`): owner wants every slide of a slider ready before swiping, but nothing loaded while the header is on screen. An IntersectionObserver (margin one screen above and below) watches every `.swiper`; when one enters the zone its own lazy images switch to `loading="eager"`; a nested slider gets only its first slide with the outer one. `sizes="auto"` (desktop cache copy) is replaced by the shown width in px, because `auto` is valid only with lazy loading. Measured before release with the same code injected (WebKit iPhone): every slider fully loaded when it reaches the screen (before: 1–2 of 4–11 photos); Panama no scrolling 17 images / 1.25 MB, scrolled to the end 52 / 3.7 MB; home 10 / 584 KB and 43 / 3.8 MB. Desktop Chrome: slider photos 263 px wide get 300–768 px files. Off switch: `KDC_SLIDER_PRELOAD_DISABLE`.
- **2.7.4:** `includes/class-kdc-slider-dots.php` (`wp_head` priority 3, `<script id="kdc-slider-dots">`): Lighthouse "Touch targets do not have sufficient size or spacing" for the 7×7 px slider dots (13 px apart; Breakdance hard-codes `pagination.clickable: true`, Swiper a11y makes each dot `role="button" tabindex="0"`). The owner keeps the design size. The dots stay visible and clickable for pointer/touch, but lose `role`, `tabindex`, `aria-label`, `aria-current`, and the dot row gets `aria-hidden="true"` (MutationObserver repeats it after Swiper updates). The sliders with dots also have arrow buttons, swipe/drag and keyboard arrow keys. Off switch: `KDC_SLIDER_DOTS_DISABLE`.
- **2.7.5:** `Kostaryka_Slider_Dots::print_position_script()` (`wp_head` priority 4, `<script id="kdc-slider-dots-position">`): home country slider (`.kdc-country-slider .custom-slider-v1`) dots were placed by `bottom: 7vh; right: 20%` while the card is centred in a slider of window height − 380 px, so the gap grew with the window (inside the card at 1512×830, 62 px below at 1920×1080, 157 px at 2560×1300; on tablets under the cookie banner; on the Panama slide touching the button). From 768 px the script centres the dots in the active card's bottom padding and horizontally on the card (offset-based; reruns on slide change, Swiper resize, load, fonts ready, card resize). Measured with the same code injected (WebKit, 8 sizes 820–3840 px, 3 slides): dots 20 px under the button, 19 px above the card edge, centred; below 768 px unchanged. Off switch: `KDC_SLIDER_DOTS_POSITION_DISABLE`.
- **2.7.6:** the 2.7.5 placement (dots inside the card) was wrong: the owner wants them under the card, as on their MacBook and in Figma (frame 5003:17141: card 567×438, `Pagination` at y 454, centred → 16 px gap). `print_position_script()` now sets the dots 16 px below the active card, centred on it. Measured with the same code injected (WebKit, 820–3840 px, 3 slides): gap 15–17 px, 0 px offset; at 1512×830 the row extends 3–16 px below the slider box but stays visible (section background continues); 390×844 unchanged.
- **2.8.0:** (1) `includes/class-kdc-2fa.php` (`Kostaryka_Two_Factor`): second login step for administrators (`manage_options`). After a correct password on `wp-login.php` the login is undone (`wp_clear_auth_cookie`, the new session token destroyed), a 6-digit code is e-mailed (WP Mail SMTP), the form `wp-login.php?action=kdc_2fa` checks it (10 min, 5 tries; token and code stored as HMAC in user meta `_kdc_2fa_pending`). Optional "Zaufaj temu urządzeniu przez 30 dni": signed cookie `kdc_2fa_trust`, path `/wp-login.php`, key includes the password hash. Interim login (session-expired modal) supported. Application passwords (MCP), REST, XML-RPC, WP-CLI and cron are not affected. Off switch: `KDC_2FA_DISABLE`. (2) Consent: the GA4 field `kdc_ga_measurement_id` is removed from "Ustawienia Globalne" (GA4 only in PixelYourSite, owner 2026-11-27); `ga_id()` reads only the constant `KDC_GA_MEASUREMENT_ID`.
- **2.8.1:** `includes/class-kdc-hardening.php` (`Kostaryka_Hardening`): `users_can_register` forced `0` and `default_role` `subscriber` (pre_option filters); REST routes `/wp/v2/users*` removed for visitors who are not logged in (the single-user route returned the admin login before); login lockout 5 failures / 15 min per `REMOTE_ADDR` (real visitor IP on this host), checked on `authenticate` priority 99, cleared on `wp_login` priority 0; neutral login error "Nieprawidłowy login lub hasło."; password reset 3 per IP per hour; e-mail to `admin_email` on `user_register` and when an account gets `administrator`; `comments_open`/`pings_open` false, `xmlrpc_enabled` false, no `X-Pingback`. Application passwords (MCP) bypass the `authenticate` filter and are not affected. Off switch: `KDC_HARDENING_DISABLE`. Server side (not plugin): `.htaccess` block `KDC Hardening` (403 for PHP in `wp-content/uploads` and `smush-webp`, `wp-comments-post.php`, `wp-trackback.php`, `xmlrpc.php`, `wp-links-opml.php`, `wp-cron.php` over HTTP, `readme.html`, `license.txt`, `wp-config-sample.php`, `wp-admin/install.php`), `DISALLOW_FILE_EDIT` in `wp-config.php`, comments closed on 577 attachments.
- **2.8.2:** "Szybki podgląd" opened an empty white popup on `/kostaryka/`, `/panama/`, `/nikaragua/`, `/o-nas/` and `/przewodnik/`: these pages show trip tiles, but `dist/main.js` loaded only on the home page, single oferta, `/oferta/` and `/kontakt/`. The page slugs now live in `Kostaryka_Trip_Map::TRIP_TILE_PAGES` (checked against every sitemap URL on 2026-11-27). A new page with trip tiles must be added to that list (owner decision: a fixed list, no automatic detection).

---

## 🖼️ FEATURE: WebP copies of the media library (`class-kdc-webp.php`)

**Date:** 2026-11-26 (plugin 2.7.0). Replaces Smush on the live site: Smush Pro has no WPMU DEV connection (no WebP ever made), and the FlyingPress build on the site has its image optimiser stubbed out.
**Files:** [`includes/class-kdc-webp.php`](includes/class-kdc-webp.php) (class `Kostaryka_Webp`), loaded from [`kostaryka-trip-map.php`](kostaryka-trip-map.php). PHP only.

- WebP files live in `wp-content/smush-webp/<path inside uploads>.webp` (legacy Smush folder name, kept to reuse the 2674 files made on 2026-11-26). Imagick, quality 72 (JPEG) / 82 (PNG), method 4, metadata stripped; kept only when ≥5 % smaller than the source, otherwise a stale copy is deleted and the source is served.
- New uploads and regenerated images: `wp_generate_attachment_metadata` schedules the single WP-Cron event `kdc_webp_convert_attachment` (~30 s later). Daily WP-Cron `kdc_webp_daily` converts attachments without the meta `_kdc_webp_v` (25 s budget per run). `delete_attachment` removes the WebP files.
- Serving: filter `flying_press_optimization:after` (priority 30) rewrites `uploads/*.jpg|jpeg|png` URLs in the cached HTML to the WebP URL when a smaller WebP exists; `<meta>` tags and JSON-LD are left alone (Open Graph keeps JPEG).
- Off switch: `define('KDC_WEBP_DISABLE', true);` in `wp-config.php`.
- Checked before release (class evaluated on the server under another name, nothing written): parses; on the cached `/oferta/panama/` it rewrote nothing yet because the 104 remaining `uploads/` images have no WebP (photos uploaded after Smush stopped, e.g. attachments 1962, 1968) and the og:image is protected — the backfill after the upload fixes that.

