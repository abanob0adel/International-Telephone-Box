# Task 04c: WooCommerce, Checkout Block (release 1.4.0, part 3 of 3)

Branch: `release/1.4.0`, after 04b · Implemented by Claude after a user report (the block checkout always showed
"Please enter a valid phone") · **Done except section 3 (version, readme)**

The Checkout **block** is a React app. Its inputs are controlled components backed by `@wordpress/data` stores. If a
script writes `input.value = '+20…'`, React overwrites it on the next render and the store never sees the change. On
top of that, shortcode-only PHP hooks such as `woocommerce_after_checkout_validation` **don't run** for the block,
which uses the Store API.

> **Verify before coding.** Install WooCommerce in Playground (the blueprint from 04b, plus a page containing the
> `woocommerce/checkout` block) and confirm the names below against the installed version's code
> (`wp-content/plugins/woocommerce/`). Use the real names if they differ, and note it in the report.
> - Cart store `wc/store/cart`: selector `getCustomerData()` → `{ billingAddress, shippingAddress }`; actions `setBillingAddress( partial )`, `setShippingAddress( partial )`.
> - Validation store `wc/store/validation`: actions `setValidationErrors( { [key]: { message, hidden } } )`, `clearValidationError( key )`. Key for the billing phone: likely `billing_phone` / `billing-phone`.
> - PHP hook for block orders: `woocommerce_checkout_validate_order_before_payment( WC_Order $order, WP_Error $errors )`.

## 1. Server side

- `woocommerce_checkout_validate_order_before_payment`: validate `$order->get_billing_phone()` (and the shipping phone
  if enabled) with `Intelebox_Validator::check()`, using the order's billing/shipping country as the hint. On failure,
  `$errors->add( 'intelebox_billing_phone', message )`. On success, if the value isn't already E.164,
  `$order->set_billing_phone( $e164 )` (and save, if that's needed at this point; verify).
- Respect `wc_validate`, `wc_shipping_phone`, and the `unavailable` code, exactly as in 04b.

## 2. Front end: `public/js/integrations/woocommerce-blocks.js`

Enqueue it only on pages where `has_block( 'woocommerce/checkout' )`. Dependencies: `wp-data`, `intl-tel-input`, and our main script.

- The main script already enhances the block's `type="tel"` inputs. The sync to React state is missing:
  - After intl-tel-input produces a value (blur → E.164, and country change), call
    `wp.data.dispatch( 'wc/store/cart' ).setBillingAddress( { phone: e164 } )` (shipping: `setShippingAddress`).
    **Don't** set `input.value` directly for the block inputs.
  - Re-attach after React re-renders: the block can replace the input node (step changes, "use same address" toggles).
    Use `wp.data.subscribe` together with the existing observer, and the `.iti-initialized` guard so a node is never initialised twice.
- Country sync (if `wc_sync_country`): subscribe to `getCustomerData().billingAddress.country`. When it changes and the
  phone is empty or untouched, call `iti.setCountry()`, using the same rule as 04b.
- Inline error: when the number is invalid on blur, call `setValidationErrors( { <phone key>: { message, hidden: false } } )`
  so the block shows its own red message under the field and blocks "Place order". Clear the error when the number is valid.
  Pass the messages from PHP via `wp_add_inline_script` + `wp_json_encode`, never `wp_localize_script` (see 1.3.0 review).

## 3. Version and readme (this task closes 1.4.0)

- Bump to **1.4.0** in all three places.
- Readme:
  - Add a "WooCommerce" description section: classic and block checkout, server validation, E.164 saved on orders,
    phone country follows billing country, and the requirement of PHP 8.1+ for server validation.
  - Add a FAQ entry: "Does it work with the WooCommerce Checkout block?"
  - Add the 1.4.0 changelog and upgrade notice. Include task 05: Arabic/RTL layout (country box on the right, setting to
    keep it on the left), country names in the site language, the Gravity Forms duplicate-field fix, full-width fields,
    and other plugins' phone fields left untouched.
  - Add `woocommerce` to Tags (max 5 tags: replace `formatting`).
  - Add libphonenumber to Included Libraries (Apache-2.0, which is GPLv3-compatible).
- Add `WC tested up to:` and `WC requires at least:` headers to the plugin file (use the version tested in Playground).

## Acceptance criteria
- [ ] Block checkout: entering `01012345678` with billing country EG places the order, and the order's billing phone is `+201012345678`.
- [ ] Block checkout: `+2010` shows the block's own inline error under the phone field, and the order can't be placed.
- [ ] If the store were bypassed (inline error hidden by DevTools), the server still rejects the order with the same message.
- [ ] Changing the billing country in the block to SA while the phone is empty switches the flag. A typed number isn't overwritten.
- [ ] Toggling "Use same address for billing" and moving between checkout steps doesn't duplicate flags or lose the number.
- [ ] Classic checkout (04b) still passes all its checks.
- [ ] Versions are 1.4.0. `php -l` and `node --check` are clean. Report the verified store, action and hook names.

## Outcome (verified in WooCommerce 11.3.1)

- Names confirmed in the installed source: `wc/store/cart` `setBillingAddress` / `setShippingAddress`,
  `wc/store/validation` `setValidationErrors` / `clearValidationError` (key `billing_phone`), PHP
  `woocommerce_checkout_validate_order_before_payment( $order, $errors )` (Store API, since 9.9) and
  `woocommerce_store_api_checkout_update_order_from_request( $order, $request )`.
- Root cause of the report: intl-tel-input rewrites the value while formatting, which React's value tracker takes for
  its own write, so `onChange` never fires and the store stays empty. React then re-renders the field empty and the
  block reports it as missing. `woocommerce-blocks.js` now pushes the field's value into the store on every input,
  country change and validation (the main script fires `intelebox:validated` after it writes the E.164 number on blur).
  The store always equals the field, so React never overwrites it.
- Block themes render the Checkout block from the template, not the page content, so `has_block()` misses it. A
  checkout page without the `[woocommerce_checkout]` shortcode is treated as the block checkout.
- When the shipping phone is a copy of the billing phone, the error is reported once.
- Tests: Arabic site, DPR 2: a valid number reaches the store and the order as `+201012345678`; an invalid one shows our
  message under the field and blocks the order; an invalid number pushed straight into the store is rejected by the
  server. The classic checkout still normalises and rejects as before.
