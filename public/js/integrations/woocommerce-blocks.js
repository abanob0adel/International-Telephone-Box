/**
 * WooCommerce Checkout block.
 *
 * The block is a React app whose inputs are controlled by the `wc/store/cart`
 * data store, and only the store reaches the order. intl-tel-input rewrites the
 * value while it formats, which React takes for its own write, so the store never
 * sees what the visitor typed; on the next render React then empties the field
 * and reports it as missing. Push every value into the store explicitly, and show
 * our validation message where the block shows its own.
 */
(function () {
  const config = window.inteleboxWooCommerceBlocks || {};
  const wpData = window.wp && window.wp.data;
  if (!wpData) return;

  // Phone inputs of the Checkout block, by id.
  const FIELDS = {
    "billing-phone": { setter: "setBillingAddress", errorKey: "billing_phone" },
    "shipping-phone": { setter: "setShippingAddress", errorKey: "shipping_phone" },
  };

  // The full international number when it is valid, else what was typed. The
  // field itself shows the number formatted for its country.
  function fullNumber(input) {
    const iti = window.intlTelInput && window.intlTelInput.getInstance(input);
    try {
      if (iti && iti.isValidNumberPrecise()) return iti.getNumber();
    } catch (e) {
      // Utils not loaded yet.
    }
    return input.value;
  }

  function push(input, field) {
    wpData.dispatch("wc/store/cart")[field.setter]({ phone: fullNumber(input) });
  }

  // The block writes the store's full number back into the field whenever it
  // re-renders, which shows the dial code twice next to the separate dial
  // code ("+20 | +2010…"). Show it formatted for its country again.
  function reformat(input) {
    const iti = window.intlTelInput && window.intlTelInput.getInstance(input);
    // Only when the box shows a separate dial code (not "Flag only").
    const box = input.closest(".iti");
    const code = box && box.querySelector(".iti__selected-dial-code");
    if (!iti || !code || !code.textContent.trim()) return;
    if (document.activeElement === input || input.value.charAt(0) !== "+") return;
    const utils = window.intlTelInput.utils;
    const country = iti.getSelectedCountry();
    if (!utils || !country || !country.iso2) return;
    // Write the value directly: setNumber() fires an input event, which makes
    // the block save the shortened number and render the full one again.
    let shown = utils.formatNumber(input.value, country.iso2, 1); // 1 = INTERNATIONAL
    const dial = "+" + country.dialCode;
    if (shown.indexOf(dial) === 0) shown = shown.slice(dial.length).trim();
    if (shown && shown.charAt(0) !== "+") input.value = shown;
  }

  const tracked = [];
  let pending = false;
  wpData.subscribe(function () {
    if (pending || !tracked.length) return;
    pending = true;
    // After React has rendered the store change (it renders asynchronously).
    setTimeout(function () {
      pending = false;
      tracked.forEach(function (input) {
        if (input.isConnected) reformat(input);
      });
    }, 50);
  });

  // The block clears the field's error on its own blur handler when the field
  // is not empty, which runs after ours; set our message once it has run.
  function showValidity(field, valid) {
    if (config.validate === false) return;
    setTimeout(function () {
      const validation = wpData.dispatch("wc/store/validation");
      if (valid) {
        validation.clearValidationError(field.errorKey);
      } else {
        validation.setValidationErrors({
          [field.errorKey]: { message: config.invalidMessage, hidden: false },
        });
      }
    }, 0);
  }

  document.addEventListener("intelebox:init", function (e) {
    const input = e.detail.input;
    const field = FIELDS[input.id];
    if (!field) return;

    input.addEventListener("input", function () {
      push(input, field);
    });
    input.addEventListener("countrychange", function () {
      push(input, field);
    });
    // Fired by the main script after it validated the number and, when valid,
    // wrote the full international number into the field.
    input.addEventListener("intelebox:validated", function (event) {
      push(input, field);
      if (input.value.trim() !== "") showValidity(field, event.detail.valid);
    });

    if (input.value) push(input, field);
    tracked.push(input);
    setTimeout(function () {
      reformat(input);
    }, 50);
  });
})();
