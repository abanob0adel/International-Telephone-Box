/**
 * WooCommerce classic checkout + My Account.
 *
 * Finds the intl-tel-input instance for the phone field(s) created by
 * international-tel-box.js (via `window.intlTelInput.getInstance` and the
 * `intelebox:init` event) and, when `wc_sync_country` is on, keeps the phone
 * country in sync with the billing/shipping country.
 *
 * Only syncs when the phone field is empty or the visitor hasn't typed in it
 * yet, and only when the country is offered by the site settings. Validation
 * and E.164-on-blur are left entirely to the main script.
 */
(function () {
  const config =
    typeof window.inteleboxWooCommerce === "object" && window.inteleboxWooCommerce
      ? window.inteleboxWooCommerce
      : {};

  const SYNC_COUNTRY = config.syncCountry !== false;
  const SHIPPING_PHONE = config.shippingPhone !== false;

  // Allowed-country set computed server side (`Intelebox_Settings::offered`).
  const OFFERED_COUNTRIES = (
    Array.isArray(config.offeredCountries) ? config.offeredCountries : []
  )
    .filter((c) => typeof c === "string")
    .map((c) => c.toLowerCase());

  const PHONES = [{ phoneId: "billing_phone", countryId: "billing_country" }];
  if (SHIPPING_PHONE) {
    PHONES.push({ phoneId: "shipping_phone", countryId: "shipping_country" });
  }

  // Per-input "visitor has typed" flag, keyed weakly so re-rendered
  // nodes don't leak.
  const touched = typeof WeakMap === "function" ? new WeakMap() : null;

  // Which country selectors already have a listener.
  const listenedCountries = Object.create(null);

  function instanceFor(el) {
    if (
      !el ||
      !window.intlTelInput ||
      typeof window.intlTelInput.getInstance !== "function"
    ) {
      return null;
    }
    try {
      return window.intlTelInput.getInstance(el);
    } catch (e) {
      return null;
    }
  }

  function isTouched(el) {
    if (touched) return Boolean(touched.get(el));
    return Boolean(el && el.__inteleboxTouched);
  }

  function markTouched(el) {
    if (touched) touched.set(el, true);
    else if (el) el.__inteleboxTouched = true;
  }

  function isEmpty(el) {
    return !el || !el.value || el.value.trim() === "";
  }

  // intl-tel-input uses lower-case ISO2; WooCommerce uses upper-case.
  function normalizeCode(code) {
    return String(code || "").trim().toLowerCase();
  }

  function syncCountry(phoneId, countryId) {
    if (!SYNC_COUNTRY) return;

    const input = document.getElementById(phoneId);
    const countryEl = document.getElementById(countryId);
    if (!input || !countryEl) return;

    const iti = instanceFor(input);
    if (!iti) return;

    const code = normalizeCode(countryEl.value);
    if (!code) return;

    // Only countries this site offers can be selected.
    if (OFFERED_COUNTRIES.indexOf(code) === -1) return;

    // Only when the phone is empty, or the visitor hasn't typed in it yet.
    if (!isEmpty(input) && isTouched(input)) return;

    setItiCountry(iti, code);
  }

  // `iti.setCountry(code)`, or intl-tel-input v29's `setSelectedCountry`.
  function setItiCountry(iti, code) {
    try {
      if (typeof iti.setCountry === "function") iti.setCountry(code);
      else if (typeof iti.setSelectedCountry === "function")
        iti.setSelectedCountry(code);
    } catch (e) {
      // Country not available in intl-tel-input; leave the current one.
    }
  }

  function listenCountry(phone) {
    if (!SYNC_COUNTRY) return;
    if (listenedCountries[phone.countryId]) return;
    listenedCountries[phone.countryId] = true;

    const handler = function () {
      syncCountry(phone.phoneId, phone.countryId);
    };

    // WooCommerce fires a jQuery `change` from select2; listen with jQuery
    // when it exists, otherwise use a native listener.
    if (window.jQuery) {
      window
        .jQuery(document.body)
        .on("change.inteleboxWooCommerce", "#" + phone.countryId, handler);
    } else {
      document.addEventListener("change", function (e) {
        if (e.target && e.target.id === phone.countryId) handler();
      });
    }
  }

  function wirePhone(input, phone) {
    if (!input || input.__inteleboxWooWired) return;
    if (!instanceFor(input)) return;

    input.__inteleboxWooWired = true;

    input.addEventListener("input", function () {
      markTouched(input);
    });

    listenCountry(phone);

    // Run once on load using the current country.
    syncCountry(phone.phoneId, phone.countryId);
  }

  function phoneFor(input) {
    if (!input) return null;
    for (let i = 0; i < PHONES.length; i++) {
      const p = PHONES[i];
      if (input.id === p.phoneId || document.getElementById(p.phoneId) === input) {
        return p;
      }
    }
    return null;
  }

  // The main script inits asynchronously; retry briefly for a short window,
  // and also listen for its `intelebox:init` event.
  function waitForInstance(phone, attempt) {
    const input = document.getElementById(phone.phoneId);
    if (!input || input.__inteleboxWooWired) return;

    if (instanceFor(input)) {
      wirePhone(input, phone);
      return;
    }

    attempt = attempt || 0;
    if (attempt < 40) {
      window.setTimeout(function () {
        waitForInstance(phone, attempt + 1);
      }, 50); // ~2 seconds total
    }
  }

  function start() {
    PHONES.forEach(function (phone) {
      waitForInstance(phone, 0);
    });
  }

  document.addEventListener("intelebox:init", function (e) {
    const detail = e && e.detail ? e.detail : {};
    const phone = phoneFor(detail.input || null);
    if (phone) wirePhone(detail.input, phone);
  });

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", start);
  } else {
    start();
  }
})();
