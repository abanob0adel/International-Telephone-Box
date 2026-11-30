# Task 05: RTL layout and compatibility with other form plugins (ships in 1.4.0)

Branch: `release/1.4.0` · Implemented by Claude (opencode lost its network connection twice) · **Done**

Two user reports from real Arabic sites:
1. **RTL:** the country box sits on the **left** of the field and the dropdown opens from the left edge, spilling past
   the field. On an Arabic site, the box should sit on the **right** and the list should align to the field's right edge.
2. **Gravity Forms (plugin 1.3.1):** a dead, unstyled "flag + 20" block appears **above** the field, plus a working
   flag inside it. Country names in the list are cut off.

## What Claude verified (WordPress 7.1, site language `ar`, `<html dir="rtl">`)

- intl-tel-input v29 **deliberately** sets `dir="ltr"` on its `.iti` container when the input is inside `[dir=rtl]`
  (`this.#S && container.setAttribute("dir","ltr")`). Only the dropdown gets `dir="rtl"`.
- Its CSS uses **physical** properties (`.iti__country-container { left: 0 }`, `.iti__arrow { margin-left }`,
  `.iti__selected-dial-code { margin-left }`, the inline dropdown `left: 0`), so flipping `dir` alone does nothing.
- The library writes the selector width into the input's inline `padding-left`, including after every country change.
- This prototype puts the box on the right, with the list right-aligned under the field (measured: box 870–963 within an
  input of 663–963; list 663–963):
  ```css
  .intelebox-rtl .iti__country-container { left: auto; right: 0; }
  .intelebox-rtl .iti__selected-dial-code { margin-left: 0; margin-right: 4px; }
  .intelebox-rtl .iti__arrow { margin-left: 0; margin-right: var(--iti-arrow-padding); }
  .intelebox-rtl.iti--inline-country-selector:not(.iti--detached-country-selector) .iti__country-selector { left: auto; right: 0; }
  .intelebox-rtl input.iti__tel-input { text-align: right; }
  ```
  ```js
  // containerClass: 'intelebox-rtl'; then mirror the padding the library writes:
  const swap = () => { const pad = input.style.paddingLeft; if (pad) { input.style.paddingRight = pad; input.style.paddingLeft = ''; } };
  new MutationObserver(swap).observe(input, { attributes: true, attributeFilter: ['style'] });
  swap();
  ```
  Still wrong in the prototype: the visual order of the selector. Reading right to left, it should be **flag, dial code,
  arrow**, with the flag at the field's outer edge. Fix it with `flex-direction` on `.iti__selected-country` and
  `.iti__selected-country-primary` (scoped to `.intelebox-rtl`), and check with a screenshot.

## 1. RTL layout

- Detect RTL per field: `getComputedStyle( input.parentElement ).direction === 'rtl'`, or the input is inside `[dir=rtl]`.
  Use computed style, because some themes set RTL in CSS only.
- New setting `rtl_layout`: `right` (default, "Arabic style: country on the right") or `left` (keep the library's
  default). Put it in the settings page **Countries** section as a two-option segmented control, using the design
  system. Add it to `defaults()` and `sanitize()`. Pass it to the front end in `inteleboxConfig.rtlLayout`.
- When RTL and `right`:
  - Pass `containerClass: 'intelebox-rtl'`.
  - Apply the padding mirror.
  - Put the CSS above in `public/css/international-tel-box.css`, with the selector-order fix.
  - Keep the digits LTR (the input stays `direction: ltr`, as the library sets it) but aligned right.
- The admin preview uses the same logic, so the owner sees what visitors see.

## 2. Country names in the site language

Pass `countryNameLocale: document.documentElement.lang || 'en'` (e.g. `ar` gives Arabic names), on the front end and in
the admin preview. The search box must still find countries by their English name and dial code; check what v29 does.

## 3. No double initialisation (the Gravity Forms report)

Likely cause, confirmed by code reading: `initializeInsideIframes()` initialises tel inputs **inside same-origin
iframes** using the parent's library. Gravity Forms AJAX forms render the response inside a hidden iframe
(`gform_ajax_frame_*`) and then copy that HTML into the page. So our generated markup gets copied as dead HTML, and our
script then initialises the copied input again.

- **Remove `initializeInsideIframes()` and its calls.** A page inside an iframe loads its own copy of the plugin if it needs one.
- Before initialising an input, skip it if another copy of intl-tel-input already owns it:
  `input.closest('.iti')`, `input.hasAttribute('data-intl-tel-input-id')`, or the class `iti__tel-input` without our
  instance (`!window.intlTelInput.getInstance(input)`).
- Clean up leftovers: if an input sits inside a `.phone-input-wrapper` from a **previous** run whose `.iti` has no live
  instance (the copied dead HTML), unwrap it, then initialise once.

## 4. Dropdown placement

Today every field uses `dropdownParent: document.body` (detached), which positions the list from the field's left edge
and lets it overflow. Use the inline dropdown by default. Detach to `body` **only** when the field is inside a popup or
dialog that clips overflow (`.elementor-popup-modal, .dialog-widget, [role=dialog], .modal`). Keep the existing high `z-index` rule.

## 5. Isolation from other copies of the library

Our overrides in `international-tel-box.css` that target bare `.iti` / `.iti__*` also restyle other plugins' phone
fields (e.g. WPForms bundles its own intl-tel-input). Add `containerClass: 'intelebox-iti'` to every field we create,
and scope **our** overrides (`international-tel-box.css`) under `.intelebox-iti`. Don't edit the vendored `intlTelInput.css`.

## Tests (required evidence)

Use the WooCommerce blueprint plus `{ "step": "setSiteLanguage", "language": "ar" }`, and a page with
`[intelebox_input]`. Check with Playwright at **deviceScaleFactor 1 and 2**:
- [ ] Shortcode page, classic checkout `/checkout-2/`, and Block checkout `/checkout/`: the country box is on the **right**,
      the list's right edge equals the field's right edge (±2px), and the list stays inside the viewport. Include screenshots.
- [ ] Visual order inside the box, right to left: flag, dial code, arrow.
- [ ] Typing `1012345678` shows the digits LTR. On blur the value is `+201012345678`.
- [ ] With `rtl_layout = left`, the layout matches 1.3.1 (library default).
- [ ] Country names show in Arabic. Searching "Egypt", "مصر" and "20" all find Egypt.
- [ ] English site (no language step): nothing changes compared with now. Include a screenshot.
- [ ] An `iframe srcdoc` page containing `<input type=tel>`: the input inside the iframe is **not** initialised by the parent.
- [ ] Simulated copied dead markup (a static `.phone-input-wrapper > .iti` with an input and no instance) ends up with **one** working field.
- [ ] WooCommerce classic country sync from 04b still works on the Arabic site.
- [ ] `php -l`, `node --check` and `composer test` pass. No version bump.

Commit early on `release/1.4.0`. Do not push.

## Outcome

**Default changed after user review (2026-11-30):** `rtl_layout` defaults to `left`. Phone numbers always read
left to right, so on Arabic sites the country box stays on the left and typing starts from the left. `right` remains
an option.

Implemented in `public/js/intelebox-layout.js` (shared by the front end and the settings preview),
`public/js/international-tel-box.js`, and `public/css/international-tel-box.css`, plus the `rtl_layout` setting.
Also fixed, found while testing: phone fields that filled their row (WooCommerce, Gravity Forms) became narrower
after enhancement, and the WooCommerce Checkout block's floating label sat under the country box.

Known limitation: with Arabic country names, the list search matches Arabic names, dial codes and ISO codes ("eg"),
but not English names. That is intl-tel-input's search, which only matches the names it displays.
