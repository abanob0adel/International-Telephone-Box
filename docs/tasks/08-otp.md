# Task 08: phone verification by one-time code (OTP), with otp.com

Branch: `feature/otp` (from `main`) · Implementer: opencode · Reviewer: Claude · Target version: 1.6.0

Read `AGENTS.md`, `ROADMAP.md` and `docs/DESIGN-SYSTEM.md` first. Do Part A, then Part B, then Part C, and commit
after each part.

## What the owner asked for

- The **Phone Box** menu gets a third page, **OTP**, next to Countries and Appearance.
- On it the site owner picks a **provider** (only otp.com for now; the code must make a second provider easy) and pastes
  that provider's **API key**.
- Every enabled phone field gets a **Send code** button. After the code is sent, a **code input** takes the place of the
  phone number. Once the code is verified, the form (or the WooCommerce checkout) can be submitted.
- The owner can turn verification **on and off** whenever they like, and choose where it applies.

## otp.com API (the only provider for now)

Base URL `https://api.otp.com/api/v1`. Every request has `Authorization: Bearer <key>` and, for POST,
`Content-Type: application/json`. Keys starting `otp_test_` are sandbox keys: nothing is sent or charged, and the code is
`123456`. Keys starting `otp_live_` are live keys. Reject `otp_pk_…` keys (those are publishable mobile keys) with a
clear message on save.

- `POST /otp/send` body `{"recipient": "+201012345678", "client_ip": "<visitor IP>", "locale": "ar"}`.
  Only `recipient` is required. Always send `client_ip` (without it otp.com uses a much tighter shared rate limit). Send
  `locale` as the first two letters of `determine_locale()`.
  - `201` → `{"otp_id": "<uuid>", "status": "pending", "channel": "sms|whatsapp|email|telegram", "masked_recipient": "+20****78", "completion": "code|inbound", "action_url": null}`.
- `POST /otp/verify` body `{"otp_id": "<uuid>", "code": "123456"}`.
  - `200` → `{"otp_id": "…", "status": "approved|pending|failed|expired", "matched": true|false}`. `matched: true` is the
    only success. `pending` + `matched:false` means a wrong code with attempts left; `failed` means no attempts left;
    `expired` means a new code is needed.
- `POST /otp/resend` body `{"otp_id": "…"}` (optionally `"channel": "sms"`). `200` → same shape as send.
- Errors are `{"error": {"type": "...", "message": "..."}}`. Switch on HTTP status and `error.type`:
  `401` bad/revoked key · `402 InsufficientFundsError` · `403 GeoBlockedError | IpReputationBlockedError | SendPolicyBlockedError`
  · `404` unknown otp_id · `409 NoEnabledChannelError | ResendNotAllowedError` · `422 InvalidRecipientError | ValidationError`
  · `429 RateLimitExceededError | ResendCooldownError` (read the `Retry-After` header, seconds) · `503` (read `Retry-After`).
- Only support `completion: "code"`. If otp.com answers `completion: "inbound"` or gives an `action_url`, call resend
  with `"channel": "sms"` once, and treat it as unavailable if that also isn't `code`.
- Terms: https://otp.com/terms-of-service · Privacy: https://otp.com/privacy-policy

## Part A: settings page and provider (server side)

### A1. Files

- `includes/otp/interface-intelebox-otp-provider.php`: `Intelebox_OTP_Provider` with
  `id(): string`, `label(): string`, `signup_url(): string`,
  `validate_key( string $key ): string` (returns '' when the format is fine, else a translated error),
  `send( string $e164, string $client_ip, string $locale ): Intelebox_OTP_Result`,
  `verify( string $otp_id, string $code ): Intelebox_OTP_Result`,
  `resend( string $otp_id, string $channel = '' ): Intelebox_OTP_Result`.
- `includes/otp/class-intelebox-otp-result.php`: a small value object: `ok` (bool), `otp_id`, `channel`, `masked`,
  `matched` (bool), `status`, `error` (one of the codes below), `retry_after` (int seconds), `raw_type` (provider's error type, for the admin log).
  Error codes: `''`, `bad_key`, `no_balance`, `blocked`, `no_channel`, `invalid_number`, `rate_limited`, `wrong_code`,
  `expired`, `too_many_attempts`, `unavailable`.
- `includes/otp/class-intelebox-otp-com.php`: the otp.com provider. Use `wp_remote_request()` with `timeout` 15. The
  HTTP call goes through a protected method, or an injected callable, so unit tests can fake responses without
  WordPress HTTP.
- `includes/otp/class-intelebox-otp.php`: `Intelebox_OTP`, the option and the registry:
  - option `intelebox_otp` (autoload yes): `enabled` (bool, default false), `provider` (default `otp_com`),
    `woocommerce` (bool, default true), `cf7` (bool, default true), `other_forms` (bool, default false),
    `if_unavailable` (`allow` | `block`, default `allow`).
  - option `intelebox_otp_api_key` (separate, **autoload no**). Never print it back. The admin field shows
    `otp_live_••••` plus the last 4 characters as a placeholder; an empty field on save keeps the stored key; a
    **Remove key** checkbox deletes it.
  - `providers()`: `array( 'otp_com' => new Intelebox_OTP_Com() )`, filtered by `intelebox_otp_providers`.
  - `is_active()`: enabled, and a key is saved.
  - `is_sandbox()`: the key starts with `otp_test_`.
  - option `intelebox_otp_last_error` (autoload no): `array( 'time' => int, 'type' => string, 'message' => string )`,
    written when the provider returns `bad_key`, `no_balance`, `blocked` or `unavailable`. Shown on the OTP page.

### A2. Admin page

Add **Phone Box → OTP** (slug `intelebox-otp`) in `Intelebox_Admin::add_menu()`, and an "OTP" tab next to Countries and
Appearance. Same design system and page layout as the other two pages; its own settings group so saving it never
touches the other options. Sections:

1. **Verification**: a toggle "Verify phone numbers with a one-time code". Help: "Visitors get a code by SMS or
   WhatsApp and must enter it before the form is sent."
2. **Provider**: a select with otp.com (the only option), a link "Get an API key" to the provider's signup URL, and the
   API key field (`type="password"`, `autocomplete="off"`). When the key is a test key, show a notice line:
   "Sandbox key: no messages are sent. Use the code 123456."
3. **Where**: three toggles:
   - "WooCommerce checkout (billing phone)": checked on the server.
   - "Contact Form 7": checked on the server.
   - "Other forms": with the help text "Checked in the browser only. A bot can skip it; use it only with forms that
     have no server check." Be honest in this wording; don't remove it.
4. **If the service is unavailable**: segmented control "Let the form through" (`allow`) / "Block the form" (`block`).
   Help: "For example when your otp.com balance runs out. Letting it through keeps orders coming in."
5. **Status**: the last provider error, if any, with its time (`human_time_diff`), else "No errors."

Sanitize everything; capability `manage_options`; Settings API nonces. Hide the WooCommerce toggle when WooCommerce
isn't active and the CF7 toggle when Contact Form 7 isn't active (keep their saved values).

### A3. Checks

Unit tests (`tests/OtpComTest.php`, `tests/OtpSettingsTest.php`) with faked HTTP responses: send success, each error
status → error code (including `Retry-After`), verify matched / wrong code / failed / expired, `inbound` handling, key
validation (`otp_test_`, `otp_live_`, `otp_pk_`, empty, junk), sanitize defaults. Commit Part A.

## Part B: the verification flow (server)

### B1. REST endpoints (`includes/otp/class-intelebox-otp-rest.php`)

Namespace `intelebox/v1`. Registered only when `Intelebox_OTP::is_active()`. They are public (visitors aren't logged
in), so `permission_callback` is `__return_true`, and abuse is stopped by the checks below. Don't require a nonce
(cached pages would break it).

- `POST /otp/send` `{ "phone": "<what the visitor typed, E.164 preferred>" }`
  1. Normalise and check the number with `Intelebox_Validator::check()`. Refuse `invalid`, `empty`, `not_allowed`
     (countries the site doesn't offer). When the validator is `unavailable` (PHP < 8.1), accept only `^\+[1-9]\d{6,14}$`.
  2. Rate limits (transients, keys hashed with `wp_hash()`):
     - same phone: one send per 30 seconds, at most 3 per 10 minutes;
     - same visitor IP: at most 5 sends per 10 minutes and 20 per day;
     - whole site: at most 100 sends per hour (filter `intelebox_otp_site_hourly_limit`).
     Over a limit → `429` with `retry_after`.
  3. Call the provider with the visitor IP (`$_SERVER['REMOTE_ADDR']`, validated with `filter_var( …, FILTER_VALIDATE_IP )`;
     filter `intelebox_otp_client_ip` so sites behind a proxy can change it; never trust `X-Forwarded-For` by default).
  4. On success, create a random `request` token (`wp_generate_password( 32, false )`) and store, for 10 minutes,
     transient `intelebox_otp_r_<wp_hash(token)>` = `{ otp_id, phone, attempts: 0 }`. Return
     `{ request, masked, channel, resend_in: 30 }`. **Never return the `otp_id`.**
- `POST /otp/verify` `{ "request": "...", "code": "123456" }`
  - Unknown/expired request → `410 expired`. More than 5 attempts on one request → `429 too_many_attempts`.
  - Provider `matched: true` → mark the phone verified (B2), delete the request transient, return `{ verified: true, phone }`.
  - Wrong code → `422 wrong_code` with `attempts_left`.
- `POST /otp/resend` `{ "request": "..." }`: the same phone limits as send; returns the same shape as send.

All errors are `WP_Error` with a translated, visitor-friendly message (Arabic must read well) and the error code
in `code`. Never pass the provider's raw message to visitors.

### B2. Remembering a verified number

- On success, set an HttpOnly, `SameSite=Lax`, `Secure` when `is_ssl()` cookie `intelebox_otp` with a random session
  token (create it if missing; 32 characters; lifetime 1 day; path `COOKIEPATH`), and store transient
  `intelebox_otp_v_<wp_hash(token)>` (1 day) = list of verified E.164 numbers (at most 5).
- For a logged-in user, also add the number to user meta `intelebox_verified_phones` (at most 5), so a returning
  customer isn't asked again for the same number.
- `Intelebox_OTP::is_verified( string $e164 ): bool` checks both. Compare normalised E.164 strings only.

### B3. Enforcement (only when `is_active()` and the location's toggle is on)

- **WooCommerce**, in `includes/integrations/class-intelebox-woocommerce.php` (reuse the existing hooks):
  - classic checkout (`validate_checkout`): if the billing phone is non-empty and not verified, add error
    "Please verify your phone number with the code we sent you." on `billing_phone`.
  - Checkout block (`validate_block_order`): same check on the order's billing phone.
  - Only the billing phone. Not My Account, not the shipping phone.
- **Contact Form 7** (`includes/integrations/class-intelebox-cf7.php`, loaded on `plugins_loaded` only when
  `defined( 'WPCF7_VERSION' )`): filters `wpcf7_validate_tel` and `wpcf7_validate_tel*`; a non-empty value that isn't
  verified → `$result->invalidate( $tag, <same message> )`.
- **If the provider is unavailable** (`bad_key`, `no_balance`, `unavailable` in the last 10 minutes, from
  `intelebox_otp_last_error`) and `if_unavailable` is `allow`, don't block the submission.
- Uninstall: delete `intelebox_otp`, `intelebox_otp_api_key`, `intelebox_otp_last_error`, and user meta
  `intelebox_verified_phones`.

### B4. Checks

Unit tests for the rate limiter (pure function: timestamps in, allowed/retry_after out), `is_verified`, and the
request/verify state machine with a fake provider. Commit Part B.

## Part C: the visitor's side (front end)

`public/js/intelebox-otp.js` (no jQuery, no build), enqueued with `international-tel-box.js` only when OTP is active.
Its config goes in `window.inteleboxConfig.otp`: `{ restUrl, locations: { woocommerce, cf7, other }, sandbox, strings }`
(all strings translated in PHP).

Which fields get the button: listen for the existing `intelebox:init` event.
- WooCommerce: `#billing_phone` (classic) and the Checkout block's billing phone, when `locations.woocommerce`.
- Contact Form 7: tel inputs inside `.wpcf7`, when `locations.cf7`.
- Every other enhanced field (including the `[intelebox_input]` shortcode), when `locations.other`.

States, per field:
1. **Number**: a **Send code** button next to the field (inside the same row, under the field on narrow screens). It is
   disabled until the number is valid (`iti.isValidNumberPrecise()`).
2. **Sending**: button busy, field read-only.
3. **Code**: the phone field is hidden and a code input takes its place: `inputmode="numeric"`,
   `autocomplete="one-time-code"`, `maxlength="8"`, a label "Enter the code sent to +20••••78 by SMS" (use the channel
   and masked number from the response), a **Verify** button, a **Change number** link (back to state 1), and
   **Resend code** with a countdown ("Resend in 30 s"). Submitting the code with Enter must verify, not submit the form.
   In sandbox, show "Sandbox: use 123456" under the input.
4. **Verified**: the phone field comes back, read-only, with a "Verified" mark (✓ and the word, not colour alone) and a
   **Change number** link that clears the verified state.
- Error messages appear under the field, `role="alert"`.
- Until the field is verified, block the form's submit (`submit` listener, capture phase) and show
  "Please verify your phone number first." For the WooCommerce Checkout block, set a `wc/store/validation` error on
  `billing_phone` instead (the existing woocommerce-blocks.js shows how).
- If the visitor edits the number after verification, go back to state 1.
- Works in RTL (logical CSS properties; the number stays LTR), on 360px wide screens, with the keyboard only, and with
  every Appearance setting (box left/right, flag only, code only).
- Styles in `public/css/international-tel-box.css`, scoped under `.intelebox-otp`, inheriting the form's font and colours;
  buttons look like a plain button of the theme (`button` element, minimal styling), never the admin design system.

## readme.txt and version (do this at the end of Part C)

- New section **= Phone verification (OTP) =** after WooCommerce: what it does, the three locations, the honest note that
  "Other forms" is browser-only, sandbox keys, and that verification needs an otp.com account (paid per message).
- **External Services**: add otp.com: what is sent (the phone number the visitor asked to verify, the visitor's IP
  address and the site language), when (only when OTP is turned on and the visitor clicks Send code), terms and privacy
  links.
- FAQ: "How do I verify phone numbers with a one-time code (OTP)?" and "Does OTP work with the WooCommerce Checkout block?"
- Bump to **1.6.0** (three places), changelog and upgrade notice. Don't tag, push or deploy.

## Out of scope

Other providers, voice calls, email codes, My Account, shipping phone, other form plugins on the server side,
webhooks, any admin log beyond the last error.

## Acceptance criteria

- With OTP off (the default), the plugin behaves exactly like 1.5.1: no REST routes, no extra script, no extra DOM.
- The API key never reaches the browser or the page source, and isn't autoloaded.
- With a sandbox key: WooCommerce classic checkout, the Checkout block and a CF7 form can be submitted only after
  verifying with 123456; submitting without verifying shows the error from the server (test by removing the button with
  dev tools).
- Rate limits return 429 with `retry_after`; the visitor sees a readable message and the countdown.
- `if_unavailable = allow` lets orders through when the key is bad; `block` stops them with a clear message.
- `php -l` on every PHP file (7.4 and 8.x), `node --check` on every JS file you touched, `composer test` passes.
- Screens checked at 1280 and 360 wide, LTR and an Arabic site, deviceScaleFactor 1 and 2.
- Finish with the summary format in `AGENTS.md`. Commit per part. Don't push or merge.
