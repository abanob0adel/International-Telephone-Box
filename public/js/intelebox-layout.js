/**
 * Layout options shared by the front end and the settings page preview, so the
 * preview always matches what visitors see.
 *
 * The single source of truth for the appearance → intl-tel-input mapping:
 * both the front-end script and the admin preview build their options only
 * through inteleboxLayout.options(input, appearance).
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

  // Shared intl-tel-input defaults; identical on the front end and in previews.
  const SHARED_OPTIONS = {
    // v29: numberDisplayFormat "INTERNATIONAL" (v17 formatOnDisplay + nationalMode false).
    numberDisplayFormat: "INTERNATIONAL",
    // v29: placeholderNumberPolicy "AGGRESSIVE" (v17 autoPlaceholder "aggressive").
    placeholderNumberPolicy: "AGGRESSIVE",
    placeholderNumberType: "MOBILE",
    // v29 accepts any valid number type, extensions included, and does not restrict typing.
    allowedNumberTypes: null,
    allowNumberExtensions: true,
    strictMode: false,
  };

  const DISPLAY_MODES = ["flag_code", "flag", "code"];
  const POSITIONS = ["left", "right"];
  const LIST_WIDTHS = ["auto", "field"];
  const MOBILE_MODES = ["dropdown", "fullscreen"];

  const DEFAULT_APPEARANCE = {
    display: "flag_code",
    position: "left",
    gap: 0,
    arrow: true,
    list_width: "auto",
    search: true,
    mobile: "dropdown",
  };

  // Inputs with a style observer attached (lockPadding attaches once).
  const locked = new WeakSet();
  // Inputs with a floating-label observer attached.
  const labelLocked = new WeakSet();
  // Normalised appearance per input, recorded by options() and reused by lockPadding().
  const appearances = new WeakMap();

  /**
   * Normalise an appearance object coming from PHP or the settings form.
   * Bad values fall back to the 1.4.2-compatible defaults.
   *
   * @param {object} appearance
   * @return {object}
   */
  function normalizeAppearance(appearance) {
    const a = appearance && typeof appearance === "object" ? appearance : {};
    const out = {};

    out.display = DISPLAY_MODES.indexOf(a.display) !== -1 ? a.display : DEFAULT_APPEARANCE.display;
    out.position = POSITIONS.indexOf(a.position) !== -1 ? a.position : DEFAULT_APPEARANCE.position;
    out.list_width = LIST_WIDTHS.indexOf(a.list_width) !== -1 ? a.list_width : DEFAULT_APPEARANCE.list_width;
    out.mobile = MOBILE_MODES.indexOf(a.mobile) !== -1 ? a.mobile : DEFAULT_APPEARANCE.mobile;

    out.arrow = a.arrow === undefined ? DEFAULT_APPEARANCE.arrow : toBool(a.arrow);
    out.search = a.search === undefined ? DEFAULT_APPEARANCE.search : toBool(a.search);

    let gap = typeof a.gap === "number" ? a.gap : parseInt(a.gap, 10);
    if (isNaN(gap)) gap = DEFAULT_APPEARANCE.gap;
    out.gap = Math.max(0, Math.min(40, Math.round(gap)));

    return out;
  }

  function toBool(value) {
    if (typeof value === "boolean") return value;
    if (typeof value === "number") return value !== 0;
    const s = String(value).toLowerCase();
    return !(s === "false" || s === "0" || s === "" || s === "no" || s === "off");
  }

  /**
   * intl-tel-input options for a field, from shared defaults plus the
   * appearance settings (see docs/tasks/06-appearance-tab.md):
   *
   *   display=flag_code -> showFlags + separateDialCode
   *   display=flag      -> showFlags, no separateDialCode
   *   display=code      -> no flags, separateDialCode, containerClass intelebox-code-only
   *   position=right    -> containerClass intelebox-box-right (any page direction)
   *   arrow=false       -> containerClass intelebox-no-arrow
   *   list_width        -> matchDropdownWidth (auto -> false, field -> true)
   *   search            -> countrySearch
   *   mobile            -> countrySelectorMode (dropdown -> DROPDOWN, fullscreen -> AUTO)
   *
   * @param {HTMLInputElement} input
   * @param {object} appearance Appearance values (intelebox_appearance keys).
   * @return {object} intl-tel-input options.
   */
  function options(input, appearance) {
    const a = normalizeAppearance(appearance);
    appearances.set(input, a);

    const classes = ["intelebox-iti"];
    if (a.position === "right") classes.push("intelebox-box-right");
    if (!a.arrow) classes.push("intelebox-no-arrow");
    if (a.display === "code") classes.push("intelebox-code-only");

    const opts = Object.assign({}, SHARED_OPTIONS, {
      showFlags: a.display !== "code",
      // `flag` keeps the national/international number as typed; no separate dial code.
      separateDialCode: a.display !== "flag",
      matchDropdownWidth: a.list_width === "field",
      countrySearch: a.search,
      // v29: "DROPDOWN" inline list; "AUTO" uses the fullscreen popup on small screens.
      // v17 always used an inline dropdown, never the fullscreen popup.
      countrySelectorMode: a.mobile === "fullscreen" ? "AUTO" : "DROPDOWN",
      containerClass: classes.join(" "),
      // Country names in the page language, e.g. Arabic on an Arabic site.
      countryNameLocale: document.documentElement.lang || "en",
    });
    if (input.closest(DETACH_LIST_INSIDE)) {
      opts.dropdownParent = input.ownerDocument.body;
    }
    return opts;
  }

  /**
   * Set a CSS property only when the value actually changes, so a style
   * MutationObserver is not retriggered endlessly.
   */
  function setProp(el, name, value) {
    if (el.style.getPropertyValue(name) !== value) el.style.setProperty(name, value);
  }

  /**
   * intl-tel-input reserves room for the country box by writing its width into
   * the input's inline padding-left, including after every country change.
   * Themes and form plugins often override input padding with !important, which
   * puts the number under the flag and dial code. Move that width into the
   * --intelebox-pad variable instead; international-tel-box.css applies it with
   * !important on the box's side (left, or right with intelebox-box-right).
   *
   * Also sets --intelebox-gap (extra space between the box and the number)
   * from the appearance passed to options() or lockPadding().
   *
   * @param {HTMLInputElement} input
   * @param {object} [appearance] Appearance values; defaults to those recorded by options().
   */
  function lockPadding(input, appearance) {
    if (appearance) appearances.set(input, normalizeAppearance(appearance));
    if (!appearances.has(input)) appearances.set(input, normalizeAppearance(null));

    // Read the recorded appearance live so a re-call with new values applies.
    const update = function () {
      const a = appearances.get(input) || normalizeAppearance(null);
      const width = input.style.paddingLeft;
      if (width) {
        input.style.removeProperty("padding-left");
        setProp(input, "--intelebox-pad", width);
      }
      setProp(input, "--intelebox-gap", a.gap + "px");
      input.classList.add("intelebox-padded");
    };

    if (!locked.has(input)) {
      locked.add(input);
      new MutationObserver(update).observe(input, { attributes: true, attributeFilter: ["style"] });
    }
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
    const boxOnRight = !!input.closest(".intelebox-box-right");
    const sameSide = pageRtl === boxOnRight;

    const update = function () {
      const width = input.style.getPropertyValue("--intelebox-pad");
      field.style.setProperty("--intelebox-box-width", sameSide && width ? width : "0px");
    };
    if (!labelLocked.has(input)) {
      labelLocked.add(input);
      new MutationObserver(update).observe(input, { attributes: true, attributeFilter: ["style"] });
    }
    update();
  }

  return {
    options: options,
    lockPadding: lockPadding,
    clearFloatingLabel: clearFloatingLabel,
    normalizeAppearance: normalizeAppearance,
    DEFAULT_APPEARANCE: DEFAULT_APPEARANCE,
  };
})();
