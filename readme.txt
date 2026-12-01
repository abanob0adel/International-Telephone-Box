=== International Telephone Box ===
Contributors: abanob0adel
Tags: telephone, international, phone, validation, woocommerce
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

International phone field with country flags, dial codes and real validation, for WooCommerce checkout and any form.

== Description ==

International Telephone Box is a WordPress plugin that provides a robust solution for handling international telephone numbers in your WordPress website. The plugin automatically enhances every `input[type="tel"]` on the site, including fields added dynamically by form builders and fields in Elementor popups. It includes:

* Separate dial code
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

= Right-to-left sites =

On Arabic and other right-to-left sites, country names follow the site language. The country box stays on the left by default, where the number starts, because phone numbers always read left to right. You can move it to the right in **Phone Box → Appearance**; it applies to every site.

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

1. Upload the `international-telephone-box` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Add `[intelebox_input]` to any page, or use any form plugin's phone (tel) field.

== Frequently Asked Questions ==

= Can I show only the flag, or put the country box on the right? =

Yes. On **Phone Box → Appearance**, choose what the country box shows (flag and dial code, flag only, or dial code only) and set **Position** to **Right**. Position applies to every site, left-to-right or right-to-left.

= Can I customize the appearance? =

Yes. **Phone Box → Appearance** controls what the country box shows, its position, the space before the number, the arrow and the country list, with a live preview. You can also add custom CSS.

= Can I limit which countries are available? =

Yes. On **Phone Box → Countries**, choose "Only selected" to offer just a chosen set of countries, or "All except selected" to remove specific countries. You can also set a default and fallback country and up to five preferred countries shown at the top.

= Does it work with the WooCommerce Checkout block? =

Yes. The number is synced to the Checkout block, an invalid number shows the block's own error message under the field, and the order is validated again on the server before payment.

= Does it work with Gravity Forms, WPForms and Contact Form 7? =

Yes, any form phone (tel) field is enhanced. If another plugin already adds its own international phone library to a field, this plugin leaves that field alone.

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

This plugin connects to the following external service:

* **IPAPI** - Used to automatically detect the user's country based on IP address to preselect the country code field.
  - What is sent: The plugin sends a request to `https://ipapi.co/json` to retrieve the user's country and location data (IP-based).
  - No personally identifiable data is stored or logged.
  - Terms: https://ipapi.co/terms/
  - Privacy: https://ipapi.co/privacy/
  - This lookup can be turned off in **Phone Box → Countries**; when it is off, no request to ipapi.co is made and the fallback country is used.

== Screenshots ==

1. Settings page: choose which countries the phone field offers.

== Changelog ==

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
