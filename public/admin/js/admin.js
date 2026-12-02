/**
 * International Telephone Box — settings page.
 *
 * Vanilla JS, no jQuery, no build step.
 */
(function () {
  "use strict";

  var data = window.inteleboxAdmin || {};
  var COUNTRIES = data.countries || {};
  var DEFAULTS = data.defaults || {};
  var MAX_PREFERRED = typeof data.maxPreferred === "number" ? data.maxPreferred : 5;

  // Saved settings, for previews on tabs whose form has no country fields.
  var SAVED_SETTINGS = data.settings || {};
  // Saved appearance, merged under unsaved form values in readAppearance().
  var SAVED_APPEARANCE = data.appearance || {};
  var APPEARANCE_DEFAULTS = data.appearanceDefaults || {};

  var STRINGS = {
    removeCountry: "Remove %s",
    noResults: "No countries found",
    selectedCount: "%d selected",
    preferredCount: "%1$d of %2$d selected",
    selectAll: "Select all visible",
    clear: "Clear",
    modeHelpAll: "Visitors can pick any country.",
    modeHelpInclude: "Visitors can only pick these countries.",
    modeHelpExclude: "These countries are removed from the list."
  };
  var S = {};
  for (var k in STRINGS) if (STRINGS.hasOwnProperty(k)) S[k] = STRINGS[k];
  if (data.strings) for (k in data.strings) if (data.strings.hasOwnProperty(k)) S[k] = data.strings[k];

  var COUNTRIES_FIELD = "intelebox_settings[countries][]";
  var PREFERRED_FIELD = "intelebox_settings[preferred_countries][]";
  var MODE_FIELD = "intelebox_settings[country_mode]";
  var INITIAL_FIELD = "intelebox_settings[initial_country]";
  var FALLBACK_FIELD = "intelebox_settings[fallback_country]";
  var GEO_FIELD = "intelebox_settings[geo_lookup]";
  var APPEARANCE_PREFIX = "intelebox_appearance[";
  var APPEARANCE_FIELD = "intelebox_appearance";

  var ALWAYS_EXCLUDED = ["il"];
  var MODES = ["all", "include", "exclude"];

  // ------------------------------------------------------------- utilities

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function fmt(str) {
    var vals = Array.prototype.slice.call(arguments, 1);
    return String(str)
      .replace(/%(\d+)\$[ds]/g, function (m, n) { return String(vals[n - 1]); })
      .replace(/%[ds]/g, function () { return String(vals.shift()); });
  }

  function qs(root, selector) { return root.querySelector(selector); }
  function qsa(root, selector) { return Array.prototype.slice.call(root.querySelectorAll(selector)); }

  function nameSel(field) { return '[name="' + field + '"]'; }

  // Localized region names, falling back to the server's English name.
  var displayNames = null;
  try {
    var locale = document.documentElement.lang || "en";
    if (typeof Intl !== "undefined" && typeof Intl.DisplayNames === "function") {
      displayNames = new Intl.DisplayNames([locale], { type: "region" });
    }
  } catch (e) {
    displayNames = null;
  }

  function localName(iso, fallback) {
    try {
      if (displayNames) {
        var n = displayNames.of(String(iso).toUpperCase());
        if (n) return n;
      }
    } catch (e) {}
    return fallback || iso;
  }

  function countryMeta(iso) {
    var c = COUNTRIES[iso] || {};
    return { name: c.name || iso, dial: c.dial || "" };
  }

  // --------------------------------------------------------------- picking

  function rowMatches(row, query) {
    if (!query) return true;
    var iso = row.getAttribute("data-iso") || "";
    var serverName = row.getAttribute("data-name") || "";
    var dial = row.getAttribute("data-dial") || "";
    var name = localName(iso, serverName);
    var hay = (name + " " + serverName + " " + dial + " +" + dial + " " + iso).toLowerCase();
    return hay.indexOf(query) !== -1;
  }

  function buildChip(iso, name, dial, hiddenName) {
    var chip = el("span", "intelebox-chip");
    chip.setAttribute("data-iso", iso);

    var flag = el("span", "iti__flag iti__" + iso);
    flag.setAttribute("aria-hidden", "true");
    chip.appendChild(flag);

    chip.appendChild(el("span", "intelebox-chip__name", name));
    if (dial) chip.appendChild(el("span", "intelebox-chip__dial", "+" + dial));

    var remove = el("button", "intelebox-chip__remove", "×");
    remove.type = "button";
    remove.setAttribute("aria-label", fmt(S.removeCountry, name));
    chip.appendChild(remove);

    if (hiddenName) {
      var hidden = document.createElement("input");
      hidden.type = "hidden";
      hidden.name = hiddenName;
      hidden.value = iso;
      chip.appendChild(hidden);
    }

    return chip;
  }

  function syncCheckedClass(list) {
    qsa(list, ".intelebox-country-row").forEach(function (row) {
      var cb = qs(row, "input[type=checkbox]");
      row.classList.toggle("intelebox-checked", !!(cb && cb.checked));
    });
  }

  function filterList(list, query) {
    var anyVisible = false;
    qsa(list, ".intelebox-country-row").forEach(function (row) {
      var match = rowMatches(row, query);
      row.hidden = !match;
      if (match) anyVisible = true;
    });
    var note = qs(list, ".intelebox-no-results");
    if (!anyVisible) {
      if (!note) list.appendChild(el("p", "intelebox-no-results", S.noResults));
    } else if (note) {
      note.parentNode.removeChild(note);
    }
  }

  // Countries picker: checkboxes are the submitted fields; chips mirror them.
  function initCountriesPicker(picker) {
    var list = qs(picker, "[data-list]");
    if (!list) return { render: function () {} };
    var search = qs(picker, "[data-search]");
    var chipsBox = qs(picker, "[data-chips]");
    var counter = qs(picker, "[data-counter]");
    var selectAllBtn = qs(picker, "[data-select-all]");
    var clearBtn = qs(picker, "[data-clear]");

    function checkboxes() { return qsa(list, "input[type=checkbox]"); }
    function checkedBoxes() { return checkboxes().filter(function (cb) { return cb.checked; }); }
    function visibleCheckboxes() {
      return qsa(list, ".intelebox-country-row").filter(function (r) { return !r.hidden; })
        .map(function (r) { return qs(r, "input[type=checkbox]"); })
        .filter(Boolean);
    }

    function render() {
      var checked = checkedBoxes();

      chipsBox.textContent = "";
      checked.forEach(function (cb) {
        var row = cb.closest(".intelebox-country-row");
        var meta = countryMeta(cb.value);
        var name = localName(cb.value, row ? row.getAttribute("data-name") : meta.name);
        var dial = (row ? row.getAttribute("data-dial") : meta.dial) || meta.dial;
        var chip = buildChip(cb.value, name, dial, null);
        chip.querySelector(".intelebox-chip__remove").addEventListener("click", function () {
          cb.checked = false;
          render();
          schedulePreview();
        });
        chipsBox.appendChild(chip);
      });

      if (counter) counter.textContent = fmt(S.selectedCount, checked.length);
      syncCheckedClass(list);
    }

    list.addEventListener("change", function (e) {
      if (e.target && e.target.type === "checkbox") render();
    });

    if (search) search.addEventListener("input", function () {
      filterList(list, search.value.trim().toLowerCase());
    });

    if (selectAllBtn) selectAllBtn.addEventListener("click", function () {
      visibleCheckboxes().forEach(function (cb) { cb.checked = true; });
      render();
      schedulePreview();
    });

    if (clearBtn) clearBtn.addEventListener("click", function () {
      checkboxes().forEach(function (cb) { cb.checked = false; });
      render();
      schedulePreview();
    });

    render();
    return { render: render };
  }

  // Preferred picker: ordered selection, max N, hidden input per chip keeps order.
  function initPreferredPicker(picker) {
    var list = qs(picker, "[data-list]");
    if (!list) return { getSelected: function () { return []; }, setSelected: function () {} };
    var search = qs(picker, "[data-search]");
    var chipsBox = qs(picker, "[data-chips]");
    var counter = qs(picker, "[data-counter]");

    var selected = [];
    var preferredAttr = picker.getAttribute("data-preferred");
    if (preferredAttr) {
      try {
        var parsed = JSON.parse(preferredAttr);
        if (Object.prototype.toString.call(parsed) === "[object Array]") {
          selected = parsed.filter(function (v) { return typeof v === "string"; });
        }
      } catch (e) {}
    }
    if (!selected.length) {
      selected = qsa(list, "input[type=checkbox]:checked").map(function (cb) { return cb.value; });
    }
    selected = selected.filter(function (iso, i, a) { return a.indexOf(iso) === i; }).slice(0, MAX_PREFERRED);

    function checkboxes() { return qsa(list, "input[type=checkbox]"); }

    // The chips' hidden inputs are the submitted fields; un-name the list checkboxes.
    checkboxes().forEach(function (cb) { cb.removeAttribute("name"); });

    function render() {
      chipsBox.textContent = "";
      selected.forEach(function (iso) {
        var row = qs(list, '.intelebox-country-row[data-iso="' + iso + '"]');
        var meta = countryMeta(iso);
        var name = localName(iso, row ? row.getAttribute("data-name") : meta.name);
        var dial = (row ? row.getAttribute("data-dial") : meta.dial) || meta.dial;
        var chip = buildChip(iso, name, dial, PREFERRED_FIELD);
        chip.querySelector(".intelebox-chip__remove").addEventListener("click", function () { toggle(iso, false); });
        chipsBox.appendChild(chip);
      });

      checkboxes().forEach(function (cb) {
        var isSelected = selected.indexOf(cb.value) !== -1;
        cb.checked = isSelected;
        cb.disabled = !isSelected && selected.length >= MAX_PREFERRED;
      });

      if (counter) counter.textContent = fmt(S.preferredCount, selected.length, MAX_PREFERRED);
      syncCheckedClass(list);
    }

    function toggle(iso, add) {
      var idx = selected.indexOf(iso);
      if (add) {
        if (idx === -1) {
          if (selected.length >= MAX_PREFERRED) return; // enforce limit
          selected.push(iso);
        }
      } else if (idx !== -1) {
        selected.splice(idx, 1);
      }
      render();
      schedulePreview();
    }

    list.addEventListener("change", function (e) {
      if (e.target && e.target.type === "checkbox") toggle(e.target.value, e.target.checked);
    });

    if (search) search.addEventListener("input", function () {
      filterList(list, search.value.trim().toLowerCase());
    });

    render();

    return {
      getSelected: function () { return selected.slice(); },
      setSelected: function (list2) { selected = (list2 || []).filter(function (v) { return typeof v === "string"; }).slice(0, MAX_PREFERRED); render(); }
    };
  }

  // ------------------------------------------------------------------ mode

  function currentMode(form) {
    var checked = qs(form, nameSel(MODE_FIELD) + ":checked");
    return checked ? checked.value : "all";
  }

  function modeHelp(mode) {
    if (mode === "include") return S.modeHelpInclude;
    if (mode === "exclude") return S.modeHelpExclude;
    return S.modeHelpAll;
  }

  function syncMode(form, pickerEl) {
    var mode = currentMode(form);
    if (pickerEl) pickerEl.hidden = mode === "all";
    var help = qs(form, "[data-mode-help]");
    if (help) help.textContent = modeHelp(mode);
  }

  // --------------------------------------------------------------- preview

  var previewInput = null;
  var previewIti = null;
  var previewTimer = null;
  var previewForm = null;

  function allCountryCodes() {
    return Object.keys(COUNTRIES).filter(function (c) { return c !== "il"; });
  }

  // `hasCountryFields`: the Countries tab submits intelebox_settings; the
  // Appearance tab does not, so read saved country settings there.
  function readState(form) {
    var saved = SAVED_SETTINGS;
    var hasCountryFields = !!qs(form, nameSel(MODE_FIELD));

    var mode = hasCountryFields ? currentMode(form) : (saved.country_mode || "all");

    var countries = hasCountryFields
      ? qsa(form, nameSel(COUNTRIES_FIELD) + ":checked").map(function (cb) { return cb.value; })
      : (saved.countries || []).slice();

    var preferred = hasCountryFields
      ? qsa(form, nameSel(PREFERRED_FIELD)).map(function (h) { return h.value; })
      : (saved.preferred_countries || []).slice();

    var initialEl = qs(form, nameSel(INITIAL_FIELD));
    var fallbackEl = qs(form, nameSel(FALLBACK_FIELD));
    var geoEl = qs(form, nameSel(GEO_FIELD));

    return {
      mode: mode,
      countries: countries,
      preferred: preferred,
      initial: initialEl ? initialEl.value : (saved.initial_country || "auto"),
      fallback: fallbackEl ? fallbackEl.value : (saved.fallback_country || "eg"),
      geo: geoEl ? !!geoEl.checked : (saved.geo_lookup === undefined ? true : !!saved.geo_lookup),
      appearance: readAppearance(form)
    };
  }

  // ------------------------------------------------------------ appearance

  function appearanceName(key) { return APPEARANCE_FIELD + "[" + key + "]"; }

  function readRadio(form, name, fallback) {
    var checked = qs(form, nameSel(name) + ":checked");
    return checked ? checked.value : fallback;
  }

  // Checkbox switch with a hidden `0` fallback sharing the name.
  function readSwitch(form, name, fallback) {
    var box = qsa(form, nameSel(name)).filter(function (el) { return el.type === "checkbox"; })[0];
    return box ? !!box.checked : !!fallback;
  }

  // Unsaved appearance values from the form, falling back to saved + defaults.
  function readAppearance(form) {
    var saved = SAVED_APPEARANCE;
    var d = APPEARANCE_DEFAULTS;

    function boolSaved(key, def) {
      var v = saved[key] === undefined ? def : saved[key];
      return v === undefined ? true : !!v;
    }

    var gap = qs(form, nameSel(appearanceName("gap")));
    var gapVal = gap ? parseInt(gap.value, 10) : (saved.gap === undefined ? (d.gap || 0) : saved.gap);
    if (isNaN(gapVal)) gapVal = 0;
    gapVal = Math.max(0, Math.min(40, gapVal));

    return {
      display: readRadio(form, appearanceName("display"), saved.display || d.display || "flag_code"),
      position: readRadio(form, appearanceName("position"), saved.position || d.position || "left"),
      gap: gapVal,
      arrow: readSwitch(form, appearanceName("arrow"), boolSaved("arrow", d.arrow)),
      list_width: readRadio(form, appearanceName("list_width"), saved.list_width || d.list_width || "auto"),
      search: readSwitch(form, appearanceName("search"), boolSaved("search", d.search)),
      mobile: readRadio(form, appearanceName("mobile"), saved.mobile || d.mobile || "dropdown")
    };
  }

  function computeOffered(state) {
    var all = allCountryCodes();
    var sel = state.countries.filter(function (c) { return all.indexOf(c) !== -1; });
    if (state.mode === "include") return all.filter(function (c) { return sel.indexOf(c) !== -1; });
    if (state.mode === "exclude") return all.filter(function (c) { return sel.indexOf(c) === -1; });
    return all.slice();
  }

  function buildPreviewConfig(state) {
    var offered = computeOffered(state);
    var preferred = state.preferred.filter(function (c) { return offered.indexOf(c) !== -1; }).slice(0, MAX_PREFERRED);

    var fallback = state.fallback;
    if (offered.indexOf(fallback) === -1) {
      fallback = preferred[0] || offered.slice().sort()[0] || "eg";
    }

    var initial;
    if (state.initial === "auto") {
      initial = fallback; // preview never calls ipapi.co
    } else {
      initial = state.initial;
      if (offered.indexOf(initial) === -1) initial = fallback;
    }

    var excludeCountries = ALWAYS_EXCLUDED.slice();
    if (state.mode === "exclude") {
      state.countries.forEach(function (c) {
        if (excludeCountries.indexOf(c) === -1) excludeCountries.push(c);
      });
    }

    return {
      onlyCountries: state.mode === "include" ? offered.slice() : [],
      excludeCountries: excludeCountries,
      countryOrder: preferred,
      initialCountry: initial,
      appearance: state.appearance
    };
  }

  function schedulePreview() {
    if (!previewInput) return;
    if (previewTimer) clearTimeout(previewTimer);
    previewTimer = setTimeout(initPreview, 0);
  }

  function initPreview() {
    if (!previewInput || typeof window.intlTelInput !== "function") return;
    var form = previewForm || previewInput.closest("form");
    var cfg = buildPreviewConfig(readState(form));

    if (previewIti && typeof previewIti.destroy === "function") previewIti.destroy();
    previewIti = null;

    // Shared + appearance-mapped options come only from inteleboxLayout.options().
    var opts = Object.assign({}, {
      countryOrder: cfg.countryOrder,
      excludeCountries: cfg.excludeCountries,
      initialCountry: cfg.initialCountry
    }, window.inteleboxLayout.options(previewInput, cfg.appearance));
    if (cfg.onlyCountries.length) opts.onlyCountries = cfg.onlyCountries;

    // Never pass initialCountryLookup here; preview never contacts ipapi.co.
    previewIti = window.intlTelInput(previewInput, opts);
    window.inteleboxLayout.lockPadding(previewInput, cfg.appearance);
    window.inteleboxLayout.clearFloatingLabel(previewInput);
  }

  // ------------------------------------------------------------------ reset

  function resetToDefaults(form, preferredApi, countriesPickerEl, countriesApi) {
    var d = DEFAULTS;

    var modeVal = MODES.indexOf(d.country_mode) !== -1 ? d.country_mode : "all";
    qsa(form, nameSel(MODE_FIELD)).forEach(function (r) { r.checked = r.value === modeVal; });

    qsa(form, nameSel(COUNTRIES_FIELD)).forEach(function (cb) { cb.checked = false; });

    var pref = (d.preferred_countries || ["eg"]).slice(0, MAX_PREFERRED);
    if (preferredApi) preferredApi.setSelected(pref);

    var initial = qs(form, nameSel(INITIAL_FIELD));
    if (initial) initial.value = d.initial_country || "auto";
    var fallback = qs(form, nameSel(FALLBACK_FIELD));
    if (fallback) fallback.value = d.fallback_country || "eg";
    var geo = qs(form, nameSel(GEO_FIELD));
    if (geo) geo.checked = d.geo_lookup === undefined ? true : !!d.geo_lookup;

    qsa(form, "[data-search]").forEach(function (s) { s.value = ""; });

    syncMode(form, countriesPickerEl);
    if (countriesApi && countriesApi.render) countriesApi.render();
    schedulePreview();
  }

  // Reset appearance keys to their defaults (client-side only; user still saves).
  function resetAppearance(form) {
    var d = APPEARANCE_DEFAULTS;
    var displayVal = d.display || "flag_code";
    var positionVal = d.position === "right" ? "right" : "left";
    var listWidthVal = d.list_width === "field" ? "field" : "auto";
    var mobileVal = d.mobile === "fullscreen" ? "fullscreen" : "dropdown";

    qsa(form, nameSel(appearanceName("display"))).forEach(function (r) { r.checked = r.value === displayVal; });
    qsa(form, nameSel(appearanceName("position"))).forEach(function (r) { r.checked = r.value === positionVal; });
    qsa(form, nameSel(appearanceName("list_width"))).forEach(function (r) { r.checked = r.value === listWidthVal; });
    qsa(form, nameSel(appearanceName("mobile"))).forEach(function (r) { r.checked = r.value === mobileVal; });

    var gap = qs(form, nameSel(appearanceName("gap")));
    if (gap) gap.value = String(d.gap === undefined ? 0 : d.gap);

    var arrow = qsa(form, nameSel(appearanceName("arrow"))).filter(function (el) { return el.type === "checkbox"; })[0];
    if (arrow) arrow.checked = d.arrow === undefined ? true : !!d.arrow;
    var search = qsa(form, nameSel(appearanceName("search"))).filter(function (el) { return el.type === "checkbox"; })[0];
    if (search) search.checked = d.search === undefined ? true : !!d.search;

    schedulePreview();
  }

  // ------------------------------------------------------------------- init

  function ready(fn) {
    if (document.readyState !== "loading") fn();
    else document.addEventListener("DOMContentLoaded", fn);
  }

  ready(function () {
    var root = document.querySelector(".intelebox-admin");
    if (!root) return;
    var form = root.querySelector("form");
    if (!form) return;

    var countriesPickerEl = qs(form, '[data-picker="countries"]');
    var preferredPickerEl = qs(form, '[data-picker="preferred"]');

    var preferredApi = preferredPickerEl ? initPreferredPicker(preferredPickerEl) : null;
    var countriesApi = countriesPickerEl ? initCountriesPicker(countriesPickerEl) : null;

    // Segmented control uses real radios; react to changes.
    qsa(form, nameSel(MODE_FIELD)).forEach(function (radio) {
      radio.addEventListener("change", function () {
        syncMode(form, countriesPickerEl);
        schedulePreview();
      });
    });
    syncMode(form, countriesPickerEl);

    // Any setting change re-runs the preview; ignore events from inside preview.
    function onSettingChange(e) {
      var t = e.target;
      if (!t || typeof t.name !== "string") return;
      if (previewInput && (t === previewInput || t.closest("[data-preview]"))) return;
      if (t.name.indexOf("intelebox_settings[") !== 0 && t.name.indexOf(APPEARANCE_PREFIX) !== 0) return;
      schedulePreview();
    }
    form.addEventListener("change", onSettingChange);
    form.addEventListener("input", onSettingChange);

    // Preview field.
    previewInput = qs(form, "[data-preview]");
    previewForm = form;
    if (previewInput) {
      previewInput.removeAttribute("name");
      ["change", "input"].forEach(function (ev) {
        previewInput.addEventListener(ev, function (e) { e.stopPropagation(); });
      });
      initPreview();
    }

    // Reset to defaults (client-side only; user still saves).
    var resetBtn = qs(form, "[data-reset]");
    if (resetBtn) resetBtn.addEventListener("click", function () {
      if (form.querySelector('[name^="' + APPEARANCE_PREFIX + '"]')) {
        resetAppearance(form);
      } else {
        resetToDefaults(form, preferredApi, countriesPickerEl, countriesApi);
      }
    });
  });

  // "Leave a review" opens WordPress.org in a new tab and records the choice
  // there; hide the request on this page too.
  document.addEventListener("click", function (e) {
    var link = e.target.closest ? e.target.closest("[data-intelebox-review-link]") : null;
    var notice = link && link.closest("[data-intelebox-review]");
    if (notice) notice.hidden = true;
  });
})();
