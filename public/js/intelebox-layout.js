/**
 * Layout options shared by the front end and the settings page preview, so the
 * preview always matches what visitors see.
 */
window.inteleboxLayout = (function () {
  // Where the country list must be detached to <body>:
  // - containers that clip overflow (popups, dialogs);
  // - form plugins whose theme CSS restyles everything inside the form, which
  //   strips the list's flags and shows its hidden screen-reader text
  //   (Gravity Forms' Orbital theme, WPForms, Formidable, Fluent Forms).
  const DETACH_LIST_INSIDE = [
    ".elementor-popup-modal", ".dialog-widget", "[role=dialog]", ".modal",
    ".gform_wrapper", ".gform-theme--framework", ".wpforms-container", ".frm_forms", ".fluentform",
  ].join(", ");

  const mirrored = new WeakSet();

  /**
   * Extra intl-tel-input options that depend on where the field sits.
   *
   * @param {HTMLInputElement} input
   * @param {string} rtlLayout "left" (default) or "right" (country box on the right on RTL pages).
   */
  function options(input, rtlLayout) {
    const isRtl = getComputedStyle(input.parentElement || input).direction === "rtl";
    const classes = ["intelebox-iti"];
    if (isRtl && rtlLayout === "right") classes.push("intelebox-rtl");

    const opts = {
      containerClass: classes.join(" "),
      // Country names in the page language, e.g. Arabic on an Arabic site.
      countryNameLocale: document.documentElement.lang || "en",
    };
    if (input.closest(DETACH_LIST_INSIDE)) {
      opts.dropdownParent = input.ownerDocument.body;
    }
    return opts;
  }

  /**
   * intl-tel-input writes the country box width into the input's padding-left,
   * including after every country change. In the right-hand layout that padding
   * belongs on the right.
   *
   * @param {HTMLInputElement} input
   */
  function mirrorPadding(input) {
    if (mirrored.has(input)) return;
    mirrored.add(input);

    const swap = function () {
      const pad = input.style.paddingLeft;
      if (input.closest(".intelebox-rtl")) {
        if (pad) {
          input.style.paddingRight = pad;
          input.style.paddingLeft = "";
        }
      } else if (input.style.paddingRight && pad) {
        // Re-initialised in the left-hand layout (settings preview): drop our copy.
        input.style.paddingRight = "";
      }
    };
    new MutationObserver(swap).observe(input, { attributes: true, attributeFilter: ["style"] });
    swap();
  }

  /**
   * Fields with a floating label inside the box (the WooCommerce Checkout
   * block) would have the label under the country box. Move the label by the
   * box width when both sit on the same side.
   *
   * @param {HTMLInputElement} input
   */
  function clearFloatingLabel(input) {
    const field = input.closest(".wc-block-components-text-input");
    if (!field) return;

    const pageRtl = getComputedStyle(field).direction === "rtl";
    const boxOnRight = !!input.closest(".intelebox-rtl");
    const sameSide = pageRtl === boxOnRight;

    const update = function () {
      const width = input.style.paddingLeft || input.style.paddingRight;
      field.style.setProperty("--intelebox-box-width", sameSide && width ? width : "0px");
    };
    new MutationObserver(update).observe(input, { attributes: true, attributeFilter: ["style"] });
    update();
  }

  return { options: options, mirrorPadding: mirrorPadding, clearFloatingLabel: clearFloatingLabel };
})();
