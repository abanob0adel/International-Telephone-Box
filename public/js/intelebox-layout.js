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

  const locked = new WeakSet();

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
   * intl-tel-input reserves room for the country box by writing its width into
   * the input's inline padding-left, including after every country change.
   * Themes and form plugins often override input padding with !important, which
   * puts the number under the flag and dial code. Move that width into the
   * --intelebox-pad variable instead; international-tel-box.css applies it with
   * !important on the box's side (left, or right in the right-hand RTL layout).
   *
   * @param {HTMLInputElement} input
   */
  function lockPadding(input) {
    if (locked.has(input)) return;
    locked.add(input);

    const update = function () {
      const width = input.style.paddingLeft;
      if (!width) return;
      input.style.removeProperty("padding-left");
      input.style.setProperty("--intelebox-pad", width);
      input.classList.add("intelebox-padded");
    };
    new MutationObserver(update).observe(input, { attributes: true, attributeFilter: ["style"] });
    update();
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
      const width = input.style.getPropertyValue("--intelebox-pad");
      field.style.setProperty("--intelebox-box-width", sameSide && width ? width : "0px");
    };
    new MutationObserver(update).observe(input, { attributes: true, attributeFilter: ["style"] });
    update();
  }

  return { options: options, lockPadding: lockPadding, clearFloatingLabel: clearFloatingLabel };
})();
