=== International Telephone Box – Phone Field with Country Code & Validation ===
Contributors: abanob0adel
Tags: phone, country code, phone validation, woocommerce, contact form 7
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.6.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

International phone field with country flags, dial codes and real validation for WooCommerce checkout, Contact Form 7, Gravity Forms and Elementor.

== Description ==

International Telephone Box adds country flags, dial codes and real phone number validation to every phone field on your WordPress site, including WooCommerce checkout, Contact Form 7, Gravity Forms and Elementor forms.

Activate it and every `input[type="tel"]` on the site gets a searchable country code dropdown with 243 countries, including fields added dynamically by form builders and fields in Elementor popups. Visitors pick their country and type their number the way they know it; you get one clean international number (E.164, for example `+201012345678`), ready for delivery companies, SMS and WhatsApp.

Documentation and live demo: https://itb.abanob.co/

= Works with =

* **WooCommerce phone validation:** classic checkout, the Checkout block and My Account, checked on the server and saved in E.164.
* **Contact Form 7:** phone field with country code.
* **Gravity Forms:** phone field with country flags, including the Orbital theme.
* **Elementor forms:** phone field with country code, including popups.
* **WPForms, Formidable and Fluent Forms:** phone fields.
* **Any form:** any `input[type="tel"]`, plus the `[intelebox_input]` shortcode.

= Arabic and right-to-left sites =

On Arabic and other right-to-left sites, country names follow the site language. The country box stays on the left by default, where the number starts, because phone numbers always read left to right. You can move it to the right in **Phone Box → Appearance**; it applies to every site.

= Features =

* Country flags and a separate dial code
* Country search in the dropdown
* Validation on blur and on submit
* E.164 formatting on blur
* A hidden `full_phone` field
* IP-based country preselection
* No jQuery requirement
* Bundled assets only (no remote CDN JavaScript, CSS or fonts)
* Mobile-friendly interface
* Customizable appearance with custom CSS
* A settings page to choose which countries are offered
* WooCommerce: classic checkout, the Checkout block and My Account, with server-side validation
* Arabic and other right-to-left sites, with country names in the site language
* Optional phone verification by one-time code (OTP) for WooCommerce checkout and Contact Form 7

= Settings =

Go to **Phone Box → Countries** in the dashboard menu to configure the phone field. You can choose which countries are offered (all, only selected, or all except selected), the default and fallback country, up to five preferred countries shown at the top of the dropdown, and whether the visitor's country is detected with ipapi.co. The page includes a live preview. With no settings saved, the field behaves exactly as it did before.

= Appearance =

**Phone Box → Appearance** controls how the phone field looks:

* **Country box:** show the flag and dial code, the flag only, or the dial code only; put the country box on the left or the right on every site, left-to-right or right-to-left.
* **Spacing:** add 0-40px of extra space between the country box and the number.
* **Arrow:** show or hide the dropdown arrow.
* **List:** fit the list to the country names or match it to the field width, toggle the list search box, and choose an inline dropdown or a full-screen list on small screens.

The Countries and Appearance pages are saved separately, and each has a live preview. With no settings saved, the field behaves exactly as it did before.

= WooCommerce =

The phone field on the classic checkout, the Checkout block and My Account → Addresses is enhanced and checked:

* Numbers are validated on the server with libphonenumber (Google's phone number data), so an invalid number, or one from a country you don't offer, stops the order with a clear message.
* Orders and customers store the number in one format, E.164 (for example `+201012345678`), ready for delivery companies, SMS and WhatsApp.
* The phone country follows the billing country while the phone field is empty.
* **Phone Box → Countries** has a WooCommerce section to turn each of these off.

Server-side validation needs PHP 8.1 or newer. On older PHP the plugin keeps working with browser validation only.

To make the phone field required, edit the Checkout page, select the Checkout block and set **Phone** to **Required** (classic checkout: Appearance → Customize → WooCommerce → Checkout).

= Phone verification (OTP) =

Ask visitors to confirm their phone number with a one-time code before a form is sent. Turn it on in **Phone Box → OTP**, pick the provider (otp.com) and paste your API key.

* **WooCommerce checkout:** the billing phone on the classic checkout and the Checkout block must be verified before the order is placed. Checked on the server.
* **Contact Form 7:** phone fields must be verified before the form is sent. Checked on the server.
* **Other forms:** optional, and checked in the browser only, so a bot can skip it.

The visitor clicks **Send code**, types the code they receive by SMS or WhatsApp, and the form can be sent. A verified number is remembered for a day, and for logged-in customers it is remembered on their account. Codes are rate-limited per number, per visitor and per site, and the API key never reaches the browser. If the service can't send codes (for example when your balance runs out), you choose whether forms go through or are blocked.

Verification needs an otp.com account, which is paid per message. With a sandbox key (`otp_test_…`) no messages are sent and the code is always `123456`, so you can try it for free.

= Shortcode =

Use `[intelebox_input]` to add a standalone phone field to any page or post. Example:

`[intelebox_input name="mobile" id="mobile" placeholder="Enter phone number" class="my-phone-field" required="true"]`

Attributes:

* `name` - the `name` attribute of the input, used when the form is submitted. Default `phone`.
* `id` - the `id` attribute of the input. Default empty; no `id` attribute is output.
* `placeholder` - the placeholder text. Default `Enter phone number`.
* `class` - extra CSS class(es) added to the container. Default empty.
* `required` - output the HTML `required` attribute when set to `true`, `1` or `yes` (case-insensitive). Default off.

== Installation ==

1. In your dashboard, go to **Plugins → Add New Plugin**, search for "International Telephone Box", then install and activate it. (Or upload the `international-telephone-box` folder to `/wp-content/plugins/` and activate it on the **Plugins** screen.)
2. Every phone (tel) field on the site now has a country code dropdown and validation. Add `[intelebox_input]` to any page for a standalone phone field.
3. Optional: choose the countries in **Phone Box → Countries** and the look in **Phone Box → Appearance**.

== Frequently Asked Questions ==

= How do I add a country code dropdown to a WordPress phone field? =

Install and activate the plugin. Every phone (`type="tel"`) field on the site gets a country flag, a dial code and a searchable list of countries, with no setup. For a standalone field, add the `[intelebox_input]` shortcode to any page or post.

= How do I validate phone numbers in WooCommerce checkout? =

Activate the plugin with WooCommerce. The phone number on the classic checkout, the Checkout block and My Account → Addresses is checked in the browser and again on the server with libphonenumber, so an invalid number, or one from a country you don't offer, stops the order with a clear message. Valid numbers are saved in E.164. Server-side validation needs PHP 8.1 or newer.

= How do I make the phone field required in WooCommerce? =

Edit the Checkout page, select the Checkout block and set **Phone** to **Required**. On the classic checkout, use Appearance → Customize → WooCommerce → Checkout.

= How do I add a country code to a Contact Form 7 phone field? =

Use Contact Form 7's `[tel]` field (for example `[tel your-phone]`). The plugin adds the country flag, dial code and validation to it automatically. On blur the value becomes the full international number, so the email you receive includes the country code.

= Does it work with Elementor forms and popups? =

Yes. The Tel field of an Elementor form gets the country code dropdown, including forms inside Elementor popups, which are enhanced when the popup opens.

= How do I verify phone numbers with a one-time code (OTP)? =

Go to **Phone Box → OTP**, turn on verification, choose otp.com and paste your API key, then choose where it applies (WooCommerce checkout, Contact Form 7, other forms). Visitors then get a **Send code** button next to the phone field.

= Does OTP work with the WooCommerce Checkout block? =

Yes. The billing phone on the Checkout block and on the classic checkout must be verified before the order is placed, and the order is checked again on the server.

= Does it work with the WooCommerce Checkout block? =

Yes. The number is synced to the Checkout block, an invalid number shows the block's own error message under the field, and the order is validated again on the server before payment.

= Does it work with Gravity Forms, WPForms and Contact Form 7? =

Yes, any form phone (tel) field is enhanced. If another plugin already adds its own international phone library to a field, this plugin leaves that field alone.

= Does it support Arabic sites? =

Yes. On Arabic and other right-to-left sites, country names are shown in the site language, and the number is still typed left to right. The country box is on the left by default; you can move it to the right in **Phone Box → Appearance**.

= Does it send visitor data anywhere? =

Only for two optional features. IP-based country detection: the visitor's browser asks ipapi.co for the visitor's country, to preselect it in the phone field; turn it off in **Phone Box → Countries** and the fallback country is used. Phone verification (OTP), off by default: when a visitor clicks **Send code**, the site sends that phone number and the visitor's IP address to otp.com. See External Services below.

= Can I limit which countries are available? =

Yes. On **Phone Box → Countries**, choose "Only selected" to offer just a chosen set of countries, or "All except selected" to remove specific countries. You can also set a default and fallback country and up to five preferred countries shown at the top.

= Can I show only the flag, or put the country box on the right? =

Yes. On **Phone Box → Appearance**, choose what the country box shows (flag and dial code, flag only, or dial code only) and set **Position** to **Right**. Position applies to every site, left-to-right or right-to-left.

= Can I customize the appearance? =

Yes. **Phone Box → Appearance** controls what the country box shows, its position, the space before the number, the arrow and the country list, with a live preview. You can also add custom CSS.

= How do I get the full international number? =

On blur, the field value becomes an E.164 number (for example `+14155552671`), and the plugin adds a hidden `full_phone` field containing the full international number.

== Included Libraries ==

This plugin includes the following libraries:

* intl-tel-input (v29.5.12) - MIT License
  - Source: https://github.com/jackocnr/intl-tel-input
  - Unminified source: https://github.com/jackocnr/intl-tel-input/tree/v29.5.12/packages/core/src
  - Copyright (c) 2014-2016 Jack O'Connor
  - Bundled files: public/js/intlTelInputWithUtils.min.js, public/css/intlTelInput.css, public/img/flags.webp, public/img/flags-2x.webp (renamed from flags@2x.webp)

* libphonenumber for PHP (lite, v9.0.44) - Apache License 2.0
  - Source: https://github.com/giggsey/libphonenumber-for-php-lite
  - Bundled in includes/vendor-prefixed/ under the namespace International_Telephone_Box\Vendor, with symfony/polyfill-mbstring (MIT). Loaded only on PHP 8.1 or newer.

* Schibsted Grotesk - SIL Open Font License 1.1 (OFL 1.1)
  - Bundled file: public/admin/fonts/schibsted-grotesk-latin-wght-normal.woff2
  - Licence: public/admin/fonts/OFL-schibsted-grotesk.txt

* JetBrains Mono - SIL Open Font License 1.1 (OFL 1.1)
  - Bundled file: public/admin/fonts/jetbrains-mono-latin-wght-normal.woff2
  - Licence: public/admin/fonts/OFL-jetbrains-mono.txt

The plugin no longer requires jQuery. If your site already loads jQuery (as Elementor does), it is used only to listen for Elementor popups opening.

== External Services ==

This plugin connects to the following external services:

* **IPAPI** - Used to automatically detect the user's country based on IP address to preselect the country code field.
  - What is sent: The plugin sends a request to `https://ipapi.co/json` to retrieve the user's country and location data (IP-based).
  - No personally identifiable data is stored or logged.
  - Terms: https://ipapi.co/terms/
  - Privacy: https://ipapi.co/privacy/
  - This lookup can be turned off in **Phone Box → Countries**; when it is off, no request to ipapi.co is made and the fallback country is used.

* **otp.com** - Used to send and check one-time codes, only when phone verification is turned on in **Phone Box → OTP** and a visitor clicks **Send code**.
  - What is sent: the phone number the visitor asked to verify, the visitor's IP address (used by otp.com against abuse), the site language, and the code the visitor types.
  - Nothing is sent while verification is off.
  - Terms: https://otp.com/terms-of-service
  - Privacy: https://otp.com/privacy-policy

== Screenshots ==

1. The phone field on a page: country flag, dial code and a formatted number.
2. The country list open, with search.
3. WooCommerce classic checkout: an invalid phone number stops the order with a clear error message.
4. The WooCommerce Checkout block with the international phone field.
5. Phone Box → Countries: offered countries, default and fallback country, preferred countries and a live preview.
6. Phone Box → Appearance: what the country box shows, its position, spacing, arrow and country list, with a live preview.
7. An Arabic (right-to-left) site: country names in Arabic, the number typed left to right.
8. Phone verification (OTP), step 1: the visitor types the number and clicks Send code.
9. Step 2: the code input takes the number's place, with Verify, Change number and a Resend countdown.
10. Step 3: the WooCommerce Checkout block with a verified billing phone; the order can now be placed.
11. Phone Box → OTP: turn verification on, choose otp.com, paste the API key and choose where it applies.

== Changelog ==

= 1.6.1 =
* New: a Documentation link to https://itb.abanob.co/ on the Plugins screen and the Phone Box pages.
* Fixed: after leaving a valid phone field, the dial code showed twice ("+20" in the country box and "+2010…" in the field). The field now shows the number formatted for its country, and forms, WooCommerce orders and Contact Form 7 still receive the full international number (for example `+201012345678`).

= 1.6.0 =
* New: phone verification by one-time code (OTP) with otp.com, in **Phone Box → OTP**. Visitors get a Send code button; WooCommerce checkout (classic and Checkout block) and Contact Form 7 are checked on the server, other forms optionally in the browser.
* New: rate limits per number, per visitor and per site; the API key is stored separately and never sent to the browser.
* New: choose whether forms go through or are blocked when the verification service is unavailable.
* New: `intelebox_otp`, `intelebox_otp_api_key` and `intelebox_otp_last_error` options and `intelebox_verified_phones` user meta; all removed on uninstall.

= 1.5.1 =
* New: a one-time, dismissible request for a WordPress.org review on the Phone Box pages, after 14 days.
* Changed: clearer plugin description.
* Fixed: the dial code now uses the same font and size as the number.
* Fixed: in Contact Form 7 (and other forms that wrap the field in an inline element), the phone field no longer stretches wider than the other fields.

= 1.5.0 =
* New: the plugin has its own **Phone Box** menu in the dashboard, with Countries and Appearance pages, ready for more sections. Links to the old Settings page redirect there.
* New: **Appearance** page. Choose what the country box shows (flag and dial code, flag only, or dial code only), put the country box on the left or right on every site, add 0-40px spacing before the number, show or hide the dropdown arrow, match the list width to the field, toggle list search, and choose a full-screen list on small screens. Includes a live preview. Countries and Appearance are saved separately.
* New: `intelebox_appearance` option; removed on uninstall.
* Changed: the "country box on right-to-left sites" setting moved to the Appearance page and now applies to every site. The old `rtl_layout` value is migrated automatically to **Position**.
* Fixed: when a theme or form plugin forces input padding (for example with `!important` on Contact Form 7 fields), the number was typed under the flag and dial code. The space next to the country box is now always kept, on the left or on the right.

= 1.4.1 =
* Fixed: in Gravity Forms (and other form plugins whose theme restyles everything inside the form), the country list lost its flags and showed hidden screen-reader text such as "No results found". The list now opens outside the form's styles, and the flag and hidden text are protected.
* New plugin banner and icon.

= 1.4.0 =
* New: WooCommerce integration for the classic checkout, the Checkout block and My Account → Addresses. Phone numbers are validated on the server and saved on orders in E.164.
* New: the phone country follows the billing country while the phone field is empty.
* New: WooCommerce section in the settings page.
* New: server-side validation with libphonenumber (needs PHP 8.1+; older PHP keeps browser-only validation). Numbers starting with 00 and Arabic-Indic digits are understood.
* New: right-to-left sites show country names in the site language. The country box stays on the left by default; a setting moves it to the right.
* Fixed: the WooCommerce Checkout block always reported "Please enter a valid phone" because the number never reached the checkout.
* Fixed: with Gravity Forms AJAX forms, a second, broken flag appeared above the phone field.
* Fixed: phone fields that fill their row no longer get narrower, and the Checkout block's label no longer covers the country box.
* Fixed: the plugin no longer restyles or re-initialises phone fields that another plugin already enhances.

= 1.3.1 =
* Fixed: country flags were missing on the settings page on high-resolution (retina) screens.

= 1.3.0 =
* New: **Settings → International Telephone Box** settings page. Choose which countries are offered (all / only selected / all except selected), the default and fallback country, up to five preferred countries, and whether to detect the visitor's country with ipapi.co. Includes a live preview, follows the admin design system, works without JavaScript, and resets to defaults. With no settings saved, the field behaves exactly as in 1.2.0.
* New: `Intelebox_Settings` class; a single `intelebox_settings` option sanitized on save and re-validated on read.
* New: `uninstall.php` removes the `intelebox_settings` option on uninstall (single site and multisite).
* Bundled the Schibsted Grotesk and JetBrains Mono fonts (SIL OFL 1.1) for the settings page.
* The IP-based country detection can be turned off in settings.

= 1.2.0 =
* Fixed: the `[intelebox_input]` field now has a `name`, so the number is submitted with the form.
* New: `name`, `id` and `required` shortcode attributes.
* Updated the bundled intl-tel-input library from v17.0.19 to v29.5.12 (newer phone number metadata, accessibility and country search improvements).
* Adapted the plugin to the new library API. Validation, country selection, formatting, geolocation and the `full_phone` hidden field keep working as before.
* jQuery is no longer required.
* Flags now use WebP images and display sharply on high-resolution screens.
* Fixed the `[intelebox_input]` shortcode field styles, which no longer matched the field's class names.
* Fixed theme button styles leaking into the country selector.
* Removed an unused legacy file.
* Tested with WordPress 7.1.

= 1.1.5 =
* Updated the country list.

= 1.1.4 =
* Fix showing popups.

= 1.1.3 =
* Fixed a global issue.

= 1.1.2 =
* Improved design and layout.

= 1.1.1 =
* Removed all external JS/CSS dependencies

= 1.1.0 =
* Fixed bugs

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.6.1 =
The dial code no longer shows twice after typing a number. Submitted numbers stay in full international format.

= 1.6.0 =
Adds optional phone verification by one-time code (OTP) with otp.com. It is off until you turn it on in Phone Box → OTP.

= 1.5.1 =
The dial code matches the number's font, Contact Form 7 phone fields keep their width, a clearer plugin description and a one-time, dismissible review request on the Phone Box pages.

= 1.5.0 =
The settings moved to their own **Phone Box** menu, with a new Appearance page. The "country box on right-to-left sites" setting moved there and is renamed **Position**; it now applies to every site (not only right-to-left pages). Existing sites keep their current choice automatically. Countries and Appearance are saved separately. Includes the 1.4.2 padding fix.

= 1.4.1 =
Fixes the country list's layout inside Gravity Forms and similar form themes.

= 1.4.0 =
Adds WooCommerce support (classic checkout, Checkout block, My Account) with server-side validation, fixes the Gravity Forms duplicate flag and improves right-to-left sites. Server-side validation needs PHP 8.1+.

= 1.3.1 =
Fixes missing country flags on the settings page on retina screens.

= 1.3.0 =
Adds a Settings → International Telephone Box page to choose which countries are offered and how the default country is picked. With no settings saved, behaviour is unchanged from 1.2.0. IP-based country detection can now be turned off.

= 1.2.0 =
Updates the bundled intl-tel-input library to v29.5.12. If you added custom CSS for the phone field, check it: the library renamed several CSS classes (for example `.iti__selected-flag` is now `.iti__selected-country`). Shortcode fields are now submitted as `phone` unless a `name` is given.

= 1.1.1 =
Removed all externally loaded assets. Please update to avoid remote dependency issues.
