# Task 07b: finish task 07 (screenshots and the 1.5.1 bump)

Branch: `listing/wporg` (already checked out) · Implementer: opencode · Reviewer: Claude

Read `AGENTS.md` and `docs/tasks/07-wporg-listing.md` first. Claude has already done most of task 07 in two
commits on this branch (`git log main..`). **Do not change those parts** unless a step below says so:

- Done: A1-A5 and A8 (`readme.txt`, plugin header), A7 (`.wordpress-org/blueprints/blueprint.json`, booted and checked),
  Part B code (`includes/class-intelebox-review-notice.php`, admin hook `intelebox_admin_notices`, CSS, JS,
  `uninstall.php`, `tests/ReviewNoticeTest.php`).
- Decided: **leave out** the `Documentation and live demo` website line. The site isn't live, and 1.5.1 would
  publish a dead link. Don't add it.

## 1. Screenshots (task 07, A6)

Write `tools/capture-screenshots.mjs` (Playwright, Chromium, ESM; `tools/` is not shipped). It must produce
`.wordpress-org/screenshot-1.png` … `screenshot-7.png`, matching the 7 captions already in `== Screenshots ==` in
`readme.txt`, in that order. Replace the old `screenshot-1.png`.

Boot two sites from the repo root (each prints its URL when ready; the blueprints already create everything needed):

```sh
npx @wp-playground/cli@latest server --port=9410 --wp=7.1 --php=8.3 --login \
  --mount=.:/wordpress/wp-content/plugins/international-telephone-box --blueprint=tools/screenshots/blueprint.json
npx @wp-playground/cli@latest server --port=9411 --wp=7.1 --php=8.3 --login \
  --mount=.:/wordpress/wp-content/plugins/international-telephone-box --blueprint=tools/screenshots/blueprint-ar.json
```

What the sites have: `/contact/` (a Contact Form 7 form: name, email, phone), `/classic-checkout/` (classic checkout,
the example product is put in the cart automatically, the phone field is right under the name), `/checkout/` (the
Checkout block), and the Phone Box pages `/wp-admin/admin.php?page=intelebox-settings` and `?page=intelebox-appearance`.
Port 9411 is the same site in Arabic. Visit `/` first in each browser context so the auto-login cookie is set.

Shots (viewport 1280 wide, `deviceScaleFactor: 2`, crop with `clip` to the part that matters, no empty admin space):

1. `/contact/`: name `Omar Hassan`, email `omar@example.com`, phone country Egypt and number `1012345678`, so the field
   shows the flag, `+20` and the formatted number. Set the country with the intl-tel-input instance
   (`window.intlTelInput.getInstance(input)`), never rely on the IP lookup.
2. `/contact/` with the country list open and `uni` typed in the list's search box.
3. `/classic-checkout/`: fill the required fields with example data (Egypt, Cairo), phone `1234`, click **Place order**,
   wait for the WooCommerce error, and crop the error together with the phone field.
4. `/checkout/` (block): a valid example number in the phone field; crop around the phone field and its neighbours.
5. Phone Box → Countries: first pick 2-3 preferred countries (e.g. Egypt, Saudi Arabia, United Arab Emirates) in the
   UI without saving; crop the header, the countries section and the live preview.
6. Phone Box → Appearance: the controls and the live preview.
7. Port 9411 `/contact/`: country list open, Arabic country names, an example number typed left to right.

Downscale with `sips` (macOS) if needed so **each file is under 1 MB** (PNG; JPG only if PNG can't get there and
then rename the captions' files accordingly; wp.org accepts `screenshot-N.jpg`). Look at every image yourself
before you finish: the flag, dial code and number must be visible and nothing overlaps. No real personal data.

## 2. Release 1.5.1 (task 07, Part B; `docs/RELEASING.md` steps 1-2 only)

- `1.5.1` in the three places: plugin header `Version:`, `INTELEBOX_VERSION`, readme `Stable tag:`. `Tested up to`
  stays `7.1`.
- Changelog `= 1.5.1 =` at the top of `== Changelog ==`:
  - `New: a one-time, dismissible request for a WordPress.org review on the Phone Box pages, after 14 days.`
  - `Changed: clearer plugin description.`
- Upgrade notice `= 1.5.1 =`: `Clearer plugin description and a one-time, dismissible review request on the Phone Box pages.`
- Keep CRLF line endings in `readme.txt` and `international-telephone-box.php`.

## Checks

```sh
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
node --check public/js/international-tel-box.js
composer test
ls -l .wordpress-org/screenshot-*
```

Commit on `listing/wporg`: one commit for the screenshots + capture script, one for the 1.5.1 bump. Don't push,
merge, tag or run any workflow. Stop the Playground servers when you finish. Finish with the summary format in
`AGENTS.md`, listing each screenshot with its size.
