# Task 07: WordPress.org listing (discoverability) and an honest review prompt

Branch: `listing/wporg` (from `main`) · Implementer: opencode · Reviewer: Claude

## Why

On 2026-12-02 the plugin had fewer than 10 active installs, 0 ratings and 0 support threads. Its listing had one
screenshot and no Live Preview. WordPress.org searches for `phone country code`, `international phone`,
`woocommerce phone validation` and `contact form 7 phone` did not show it in the top 40 results. The plugins that
rank are named after exactly what people search for (`country-phone-field-contact-form-7`,
`country-code-field-for-elementor-form`, `smart-phone-field-for-gravity-forms`).

The plugin already does more than those. This task makes the listing say so in the words people search for, and makes
it easy to try. **No new plugin features.**

Read `AGENTS.md` and `docs/RELEASING.md` first. Follow
https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/ and
https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/ for every listing change.

## Part A: listing only (no version bump)

These ship with the **Update WordPress.org readme and assets** workflow (`assets.yml`), because `Stable tag` stays
`1.5.0`. Do not run the workflow. The owner runs it after review.

### A1. Display name (`=== … ===` line in `readme.txt`)

Change it to:

`=== International Telephone Box – Phone Field with Country Code & Validation ===`

- Do not add more keywords than that. WordPress.org reviewers reject keyword-stuffed names.
- Do not change the slug, the text domain or the `Plugin Name:` header. The plugin keeps its name inside WordPress.

### A2. Tags

The listing shows and searches only the first 5 tags. Replace the line with:

`Tags: phone, country code, phone validation, woocommerce, contact form 7`

### A3. Short description (the line under the header, at most 150 characters)

Answer-first, with the words people search for. Suggested text (keep it at most 150 characters):

`International phone field with country flags, dial codes and real validation for WooCommerce checkout, Contact Form 7, Gravity Forms and Elementor.`

### A4. Description (`== Description ==`)

Rewrite the opening, keeping every existing fact. Remove nothing that is still true; invent nothing.

- First paragraph: one sentence saying what it does, then where it works. Use this sentence as the base:
  "International Telephone Box adds country flags, dial codes and real phone number validation to every phone field
  on your WordPress site, including WooCommerce checkout, Contact Form 7, Gravity Forms and Elementor forms."
- Then a short **"Works with"** list, one line each, written the way people search:
  - WooCommerce phone validation: classic checkout, the Checkout block and My Account, checked on the server, saved in E.164
  - Contact Form 7 phone field with country code
  - Gravity Forms phone field with country flags (including the Orbital theme)
  - Elementor form phone field with country code, including popups
  - WPForms, Formidable and Fluent Forms phone fields
  - Any `input[type="tel"]`, plus the `[intelebox_input]` shortcode
- Then **"Arabic and right-to-left sites"** (already in the readme; keep it, move it up after "Works with").
- Keep the Settings, Appearance, WooCommerce and Shortcode sections, the External Services section and the Included
  Libraries section, word for word except where a fact needs the new order.
- Add one line linking the website: `Documentation and live demo: https://international-telephone-box.abanob.co`
  (the site is not deployed yet; put the line in, and say so in your summary so the owner can hold the asset update
  until the site is live).
- Never mention excluded countries. Say "243 countries" where a count is needed.

### A5. FAQ (`== Frequently Asked Questions ==`)

Keep the existing questions. Add these, answer-first, using only facts already in `readme.txt`:

- How do I add a country code dropdown to a WordPress phone field?
- How do I validate phone numbers in WooCommerce checkout?
- How do I add a country code to a Contact Form 7 phone field?
- Does it work with Elementor forms and popups?
- How do I make the phone field required in WooCommerce? (the readme already has the answer; move it into the FAQ too)
- Does it send visitor data anywhere? (ipapi.co lookup, and how to turn it off)
- Does it support Arabic sites?

### A6. Screenshots: 7 real ones

Replace `.wordpress-org/screenshot-1.png` and add `screenshot-2.png` … `screenshot-7.png`, in this order, with
captions in `== Screenshots ==` that match (one line each, saying what the picture shows):

1. The phone field on a page: flag, dial code and a formatted number.
2. The country list open, with search.
3. WooCommerce classic checkout: an invalid number stopped with the error message.
4. The WooCommerce Checkout block with the phone field.
5. **Phone Box → Countries** (offered countries, default and fallback, preferred countries, the live preview).
6. **Phone Box → Appearance** (display, position, spacing, arrow, list, the live preview).
7. An Arabic (right-to-left) site: Arabic country names, the number left to right.

How to take them:
- Boot WordPress with the plugin as in `docs/TESTING.md`
  (`npx @wp-playground/cli@latest server … --blueprint=tests/e2e/blueprint-woocommerce.json --login`) and capture with
  Playwright (Chromium) at a 1280px wide viewport, device scale factor 2 for sharpness, then downscale so each file is
  under 1 MB. PNG, or JPG if PNG is too big.
- For screenshot 7, set the site language to Arabic in that Playground (`setSiteLanguage` step or Settings → General).
- Use realistic but clearly example data (e.g. `+20 10 1234 5678`). No real customer data.
- Crop to the part that matters; don't ship full empty admin screens.
- Put any capture script under `tools/` (already excluded from the zip by `.distignore`).

### A7. Live Preview on WordPress.org

Add `.wordpress-org/blueprints/blueprint.json`. The asset workflow syncs `.wordpress-org/` to SVN `assets/`, and
WordPress.org shows a **Live Preview** button when `assets/blueprints/blueprint.json` exists.

- Base it on `tests/e2e/blueprint-woocommerce.json`, but:
  - install this plugin from WordPress.org (`installPlugin` with `"resource": "wordpress.org/plugins", "slug": "international-telephone-box"`), not from a mount;
  - install and activate WooCommerce, create the test product, enable cash on delivery, and make the phone field required, as the test blueprint does;
  - set `landingPage` to the classic checkout page with the product already in the cart if that can be done in the
    blueprint (e.g. `/checkout/?add-to-cart=<id>`; look up the product ID in the `runPHP` step or create it with a
    fixed slug). Otherwise land on the product page. A visitor must see the phone field within one click;
  - keep `"login": true` so `/wp-admin/admin.php?page=…` for Phone Box is reachable, and mention that page in the
    blueprint's `meta` description;
  - add `"preferredVersions": { "php": "8.3", "wp": "latest" }` so server validation is active.
- Validate it: boot it with `npx @wp-playground/cli@latest server --blueprint=.wordpress-org/blueprints/blueprint.json`
  and confirm the landing page shows the enhanced phone field. Say in your summary that you did, and what you saw.

### A8. Plugin header description (shown in WordPress → Plugins)

In `international-telephone-box.php`, change `Description:` to:
`Country flags, dial codes and real validation for every phone field, including WooCommerce checkout, Contact Form 7, Gravity Forms and Elementor forms.`
This is a header change only; it doesn't need a version bump to be correct, but it reaches sites only with the next
release (Part B).

## Part B: an honest review prompt (release 1.5.1)

Ratings feed the WordPress.org search ranking, and the plugin has none. Ask real users, politely, once.

- New class `International_Telephone_Box\Intelebox_Review_Notice` (`includes/class-intelebox-review-notice.php`),
  loaded from the main class in admin only.
- On activation (and, for existing installs, the first admin load after updating), store the time in option
  `intelebox_installed_at` if it doesn't exist.
- Show an admin notice **only**:
  - to users with `manage_options`;
  - **only on the plugin's own Phone Box pages** (never on the Dashboard, Plugins list or other plugins' screens);
  - when at least 14 days have passed since `intelebox_installed_at`;
  - when it hasn't been dismissed.
- Text (translatable, `international-telephone-box` text domain), plain and short:
  "Is International Telephone Box useful on your site? A short, honest review on WordPress.org helps other site owners
  find it." Buttons: **Leave a review** (opens
  `https://wordpress.org/support/plugin/international-telephone-box/reviews/#new-post` in a new tab and dismisses for
  good), **Maybe later** (hides for 30 days), **Don't ask again** (dismisses for good).
- Never offer anything in exchange for a review, never ask for a 5-star rating specifically, never block or nag.
- Dismiss through a nonce-checked admin-post or AJAX handler with a capability check. Store the state in
  user meta `intelebox_review_notice` (`dismissed` or a snooze timestamp), so each admin decides for themselves.
- Style it with the existing admin design system (`docs/DESIGN-SYSTEM.md`); no new components.
- Remove `intelebox_installed_at` and the user meta in `uninstall.php`.
- Unit tests in `tests/` for the "should the notice show" logic (days elapsed, dismissed, snoozed, not yet installed).

Release 1.5.1 following `docs/RELEASING.md` steps 1–3 only (bump the three version strings, add the changelog and
upgrade notice entries). Don't tag, push or deploy.

Changelog entry:
- New: a one-time, dismissible request for a WordPress.org review on the Phone Box pages, after 14 days.
- Changed: clearer plugin description.

## Out of scope (the owner does these by hand; list them at the end of your summary as reminders)

- Requesting translation editor (PTE) rights for Arabic on translate.wordpress.org and translating the plugin.
- Running `assets.yml` after review, and holding the website link until the site is live.
- Tagging and deploying 1.5.1.

## Acceptance criteria

- `readme.txt` passes the official validator (https://wordpress.org/plugins/developers/readme-validator/), or, if you
  can't reach it, a manual check against the readme format doc. Say which you did.
- Short description is at most 150 characters (state the count). Exactly 5 tags.
- 7 screenshots in `.wordpress-org/`, each under 1 MB, captions match the order. List each file with its size.
- The Live Preview blueprint boots and lands on a page with the enhanced phone field.
- The review notice shows only under the conditions above; unit tests pass (`composer test`).
- The checks in `AGENTS.md` pass (`php -l` on every PHP file, `node --check` on the front-end script).
- No mention of excluded countries anywhere you touched. No fake reviews, ratings or install counts anywhere.
- Commit on `listing/wporg` with clear messages (one for Part A, one for Part B). Do not push or merge.

Finish with the summary format in `AGENTS.md`.
