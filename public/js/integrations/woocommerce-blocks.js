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

  function push(input, field) {
    wpData.dispatch("wc/store/cart")[field.setter]({ phone: input.value });
  }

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
  });
})();
