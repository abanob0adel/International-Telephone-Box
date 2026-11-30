/**
 * WooCommerce classic checkout + My Account.
 *
 * When `wc_sync_country` is on, the phone country follows the billing/shipping
 * country, but only while the phone field is empty. A number that is already
 * there (typed, autofilled, or saved on the customer's account) carries its own
 * country and is never changed. Validation and E.164-on-blur stay in the main
 * script.
 */
(function () {
  const config = window.inteleboxWooCommerce || {};
  if (config.syncCountry === false) return;

  // Allowed-country set computed server side (`Intelebox_Settings::offered`).
  const offered = (config.offeredCountries || []).map((c) => String(c).toLowerCase());

  const pairs = [{ phoneId: "billing_phone", countryId: "billing_country" }];
  if (config.shippingPhone !== false) {
    pairs.push({ phoneId: "shipping_phone", countryId: "shipping_country" });
  }

  function sync(pair) {
    const input = document.getElementById(pair.phoneId);
    const countryEl = document.getElementById(pair.countryId);
    if (!input || !countryEl || input.value.trim() !== "") return;

    const iti = window.intlTelInput && window.intlTelInput.getInstance(input);
    // WooCommerce uses upper-case ISO2; intl-tel-input uses lower-case.
    const code = String(countryEl.value || "").toLowerCase();
    if (!iti || !code || offered.indexOf(code) === -1) return;

    iti.setSelectedCountry(code);
  }

  function syncAll() {
    pairs.forEach(sync);
  }

  // WooCommerce changes the country through select2 and fires a jQuery
  // `change` event, which native listeners don't receive. jQuery is always
  // present on classic checkout and My Account.
  if (window.jQuery) {
    pairs.forEach(function (pair) {
      window.jQuery(document.body).on("change", "#" + pair.countryId, function () {
        sync(pair);
      });
    });
  }

  // The main script fires this once per field after intl-tel-input is ready.
  // If it already ran before this file loaded, sync right away instead.
  document.addEventListener("intelebox:init", syncAll);
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", syncAll);
  } else {
    syncAll();
  }
})();
