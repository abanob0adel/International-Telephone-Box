# Task 06: Appearance tab (release 1.5.0)

Branch: `release/1.5.0` (from `release/1.4.2`, which holds the unreleased padding fix) · Implementer: opencode · Reviewer: Claude

Add an **Appearance** tab to the settings page so the site owner controls how the phone field looks. Follow
`docs/DESIGN-SYSTEM.md` exactly. Reuse its components (segmented control, toggle, underline input) and add nothing new
unless the spec says so.

## 1. Storage: a second option

Add a separate option so saving one tab never resets the other:

- Option `intelebox_appearance`, settings group `intelebox_appearance_group`. Register both in a new class
  `International_Telephone_Box\Intelebox_Appearance` (`includes/class-intelebox-appearance.php`). Copy the pattern
  from `Intelebox_Settings`: `defaults()`, `get()` (merge over defaults and re-sanitise), `sanitize()`.
- Keys:

| Key | Values | Default | Maps to |
|---|---|---|---|
| `display` | `flag_code` / `flag` / `code` | `flag_code` | `flag_code`: showFlags + separateDialCode; `flag`: showFlags, no separateDialCode; `code`: no flags, separateDialCode |
| `position` | `left` / `right` | `left` | country box side, on **every** page (LTR or RTL) |
| `gap` | integer 0–40 (px) | `0` | extra space between the box and the number, on top of what intl-tel-input reserves |
| `arrow` | bool | `true` | show the dropdown arrow |
| `list_width` | `auto` / `field` | `auto` | `matchDropdownWidth`: `false` / `true` |
| `search` | bool | `true` | `countrySearch` |
| `mobile` | `dropdown` / `fullscreen` | `dropdown` | `countrySelectorMode`: `"DROPDOWN"` / `"AUTO"` (AUTO uses the fullscreen popup on small screens) |

- **Migration from 1.4.x:** `intelebox_settings[rtl_layout]` (`left`/`right`, RTL pages only) moves to `position`.
  - In `Intelebox_Appearance::get()`: when the `intelebox_appearance` option does not exist yet, use `'right'` for
    `position` if the stored `rtl_layout` is `'right'`.
  - Remove `rtl_layout` from `Intelebox_Settings` (defaults, sanitize) and from the Countries tab. Old stored values are
    ignored after that.
- Add `intelebox_appearance` to `uninstall.php`.

## 2. Front end

Pass the appearance to the front end in `inteleboxConfig.appearance`, using `wp_add_inline_script` and
`wp_json_encode` as now. In `public/js/intelebox-layout.js`, change `options(input, rtlLayout)` to
`options(input, appearance)`. It returns the intl-tel-input options for the table above, plus `containerClass`:

- always `intelebox-iti`
- `intelebox-box-right` when `position === 'right'`. This **replaces** `intelebox-rtl` and no longer depends on page direction.
- `intelebox-no-arrow` when `arrow` is false

Rename every `.intelebox-rtl` selector in `public/css/international-tel-box.css` to `.intelebox-box-right`. The rules
themselves stay the same. Rename it in `intelebox-layout.js` too (`lockPadding`, `clearFloatingLabel`).

- **Gap:** `lockPadding` also sets `--intelebox-gap` (e.g. `"8px"`) on the input. Both padding rules become
  `calc(var(--intelebox-pad) + var(--intelebox-gap, 0px))`.
- **No arrow:** `.intelebox-iti.intelebox-no-arrow .iti__arrow { display: none; }`. Also remove the arrow's margin so
  the box doesn't keep an empty gap.
- **Code only:** with `showFlags: false`, intl-tel-input still renders the box. Check that the dial code is readable and
  that the padding (`lockPadding`) still matches the box width.
- **Flag only:** `separateDialCode: false` means the field holds the national or international number as typed. The
  existing blur behaviour (E.164 on blur) and the WooCommerce block sync must keep working. The block sync pushes
  whatever is in the field, which is fine.

The front-end script and the admin preview must both build the options **only** through
`inteleboxLayout.options(input, appearance)`. Don't duplicate the mapping in two places.

## 3. Admin: tabs

- Add two tabs at the top of the page, under the title: **Countries** (everything that exists today) and **Appearance**.
  - Use `?page=intelebox-settings&tab=appearance`, real links that work without JS.
  - Style: pill tabs like the segmented control, but as links. The active tab gets `aria-current="page"`.
- Each tab is its own `<form action="options.php">` with its own `settings_fields()`.
- **Appearance tab sections** (two-column layout as in the design system):
  1. **Country box**: `display` (segmented, 3 options) and `position` (segmented: Left / Right).
  2. **Spacing**: `gap` (number input, 0–40, with a "px" suffix, underline style).
  3. **List**: `list_width` (segmented: Fit country names / Same as field), `search` (toggle), `mobile` (segmented: Dropdown / Full screen).
  4. **Arrow**: the `arrow` toggle.
  5. **Preview**: the same live preview component as the Countries tab. It re-initialises on every change, using the
     saved country settings plus the unsaved appearance values.
- "Save changes" and "Reset to defaults" buttons for this tab.
- Make every label and help text translatable, and escape all output.

## 4. Readme and version
Bump to **1.5.0** in all three places. Readme:
- Add an "Appearance" section to the Description.
- Add a FAQ entry: "Can I show only the flag, or put the country box on the right?"
- 1.5.0 changelog: include the 1.4.2 padding fix, which was never released on its own.
- Upgrade notice: mention that the RTL position setting moved to the Appearance tab and now applies to every site.

## Acceptance criteria (Claude will verify in Playground at DPR 1 and 2)
- [ ] Defaults: the front end looks and behaves exactly like 1.4.2.
- [ ] `display=flag` hides the dial code. `display=code` hides the flag and shows "+20". In both, the number starts after the box (no overlap).
- [ ] `position=right` puts the box on the right on an English (LTR) page **and** on an Arabic page. The number never overlaps the box.
- [ ] `gap=12` adds 12px between the box and the number, on the box's side.
- [ ] `arrow=false` hides the arrow, with no leftover gap.
- [ ] `list_width=field` makes the list the same width as the field.
- [ ] `search=false` removes the search box.
- [ ] `mobile=fullscreen` shows the fullscreen list at 390px width.
- [ ] Saving the Appearance tab doesn't change the Countries settings, and saving Countries doesn't change Appearance.
- [ ] A 1.4.x site with `rtl_layout=right` shows the box on the right after updating, without saving anything.
- [ ] WooCommerce block checkout: a valid number still reaches the order as E.164 in all three `display` modes.
- [ ] `php -l` passes on 7.4 and 8.5, `node --check` passes, `composer test` passes (add tests for `Intelebox_Appearance::sanitize` and the migration).
