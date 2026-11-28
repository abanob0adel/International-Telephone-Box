# Task 04b: WooCommerce, classic checkout and My Account (release 1.4.0, part 2 of 3)

Branch: `release/1.4.0`, after 04a · Implementer: opencode · Reviewer: Claude

The phone field already gets flags on WooCommerce pages, because `billing_phone` is `type="tel"`. This task makes it
**correct**: server validation, the saved number normalised to E.164, and the phone country following the billing country.

Load all code here only when WooCommerce is active (`class_exists( 'WooCommerce' )` on `plugins_loaded`). Put it in
`includes/integrations/class-intelebox-woocommerce.php` (namespace `International_Telephone_Box\Integrations`).

## 1. Settings: a new "WooCommerce" section on the settings page

Show it only when WooCommerce is active. Follow `docs/DESIGN-SYSTEM.md`, and use the same toggle component as Privacy.
Keys in `intelebox_settings` (add them to `defaults()` and to `sanitize()`):

| Key | Default | Label |
|---|---|---|
| `wc_validate` | `true` | "Validate phone numbers at checkout" |
| `wc_sync_country` | `true` | "Match the phone country to the billing country" |
| `wc_shipping_phone` | `true` | "Also apply to the shipping phone" |

## 2. Server side (classic/shortcode checkout and My Account)

- `woocommerce_after_checkout_validation( $data, $errors )`: for `billing_phone`, plus `shipping_phone` if enabled and
  present, run `Intelebox_Validator::check( $value, $data['billing_country'] or shipping_country )`. On failure, call
  `$errors->add( 'validation', $label . ': ' . Intelebox_Validator::message( $code ) )` so WooCommerce shows it in its own notice.
- `woocommerce_checkout_posted_data`: replace the phone values with `e164` when the check passes. The order and the
  customer then store `+201012345678`.
- My Account → Addresses: `woocommerce_after_save_address_validation( $user_id, $address_type )` validates the same way
  (`wc_add_notice( ..., 'error' )`), and `woocommerce_process_myaccount_field_billing_phone` (and `_shipping_phone`) returns e164.
- When the validator returns `unavailable` (PHP < 8.1), do nothing: no error, and the value stays as entered.

## 3. Front end (classic checkout and My Account only; blocks are 04c)

In a new `public/js/integrations/woocommerce-classic.js`, enqueued only on `is_checkout() || is_account_page()` and only
when not a blocks page:
- Find the intl-tel-input instance for `#billing_phone` (and `#shipping_phone`) with
  `window.intlTelInput.getInstance( el )`. The main script creates it, so wait for it with a short retry or a custom event.
  Add `document.dispatchEvent( new CustomEvent( 'intelebox:init', { detail: { input, iti } } ) )` to the main script
  right after each init, and listen for that event.
- Country sync (if `wc_sync_country`): on `change` of `#billing_country` (WooCommerce fires a jQuery `change` from
  select2, so listen with jQuery when `window.jQuery` exists, otherwise use a native listener), call `iti.setCountry( code )` **only if**:
  - the phone input is empty, or the visitor hasn't typed in it yet (track an `input` flag), **and**
  - the country is offered by the settings.

  Also do this once on load, using the current billing country.
- Don't change validation or E.164-on-blur behaviour. The main script already does that.

## 4. Testing setup (for the implementer and for Claude)

Add `tests/e2e/blueprint-woocommerce.json`, a Playground blueprint that:
- installs WooCommerce (latest),
- activates our plugin from the mount,
- creates one simple product priced 10,
- creates a page with `[woocommerce_checkout]` (classic),
- turns on cash on delivery.

Document in `docs/TESTING.md` how to run it with
`npx @wp-playground/cli@latest server --wp=7.1 --php=8.3 --mount=.:/wordpress/wp-content/plugins/international-telephone-box --blueprint=tests/e2e/blueprint-woocommerce.json --login`.

## Acceptance criteria
- [ ] Classic checkout with `billing_phone = "01012345678"` and billing country EG: the order is placed, and the order's billing phone is `+201012345678`.
- [ ] Classic checkout with `billing_phone = "+2010"`: the order is **not** placed, and WooCommerce's notice shows "Billing Phone: Please enter a valid phone number."
- [ ] Include mode `['sa','ae']` with an Egyptian number: rejected with the not-accepted message.
- [ ] Changing the billing country to Saudi Arabia while the phone field is empty switches the flag to SA. After the visitor types a number, changing the country doesn't touch it.
- [ ] With WooCommerce inactive, none of this code loads and the settings section is hidden.
- [ ] On PHP < 8.1, checkout behaves exactly like 1.3.1.
- [ ] `php -l` and `node --check` are clean. No version bump.
