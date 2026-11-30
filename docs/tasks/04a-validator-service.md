# Task 04a: Server-side phone validator (release 1.4.0, part 1 of 3)

Branch: `release/1.4.0` · Implementer: opencode · Reviewer: Claude

Integrations need one PHP service that answers: "Is this number valid, and is its country allowed by the site's
settings?" Build that service, plus the tooling to ship a third-party library safely. **No WooCommerce code in this task.**

## 1. Dependency: libphonenumber (lite), prefixed

- Add `composer.json` (dev tooling only; the plugin must not require Composer at runtime).
  Require `giggsey/libphonenumber-for-php-lite` `^9.0`.
- Prefix it with Strauss (`brianhenryie/strauss`) into `includes/vendor-prefixed/`, using the namespace prefix
  `International_Telephone_Box\Vendor\`. That way, another plugin that bundles libphonenumber can't conflict with ours.
  Commit `includes/vendor-prefixed/` (WordPress.org installs from SVN, not Composer). Keep `/vendor` ignored.
- Add a `composer run prefix` script. Note in `docs/RELEASING.md` that dependency updates require running it and committing the result.
- The library needs PHP 8.1. The plugin still declares `Requires PHP: 7.4`. Load the library **only** when
  `version_compare( PHP_VERSION, '8.1', '>=' )`. On older PHP, every server check returns "valid" without touching the
  number, so behaviour is exactly as in 1.3.1. Don't fatal, and don't show an admin notice in this task.

## 2. `International_Telephone_Box\Intelebox_Validator`

File `includes/class-intelebox-validator.php`.

```php
/**
 * @param string $raw          What the visitor submitted (any format).
 * @param string $country_hint ISO2 to parse national numbers with (e.g. billing country). Optional.
 * @return array{ ok: bool, e164: string, country: string, code: string }
 *   code: '' | 'empty' | 'invalid' | 'not_allowed' | 'unavailable'
 */
public static function check( string $raw, string $country_hint = '' ): array
```

Rules:
- Trim the input. An empty value returns `ok=true, code='empty'`. Whether a field is required is the form's job, not ours.
- Parse it with the hint, or as international if it starts with `+`. Use `isValidNumber()`, not `isPossibleNumber()`.
- Get the number's region (`getRegionCodeForNumber`) and lower-case it:
  - If it's `il`, or the dial code is 972, return `not_allowed`.
  - If it isn't in the offered set from `Intelebox_Settings::get()` (`include` / `exclude` modes), return `not_allowed`.
- If valid and allowed, return `e164` from `format( E164 )`.
- On PHP < 8.1, or if the library fails to load, return `ok=true, code='unavailable', e164=$raw`.
- Add `public static function message( string $code ): string`, which returns translatable, user-facing messages:
  - `invalid` → "Please enter a valid phone number."
  - `not_allowed` → "Phone numbers from this country are not accepted."

  The messages must not name any specific country.
- Add `public static function is_available(): bool`.

## 3. Tests

Add PHPUnit (dev dependency) with `tests/ValidatorTest.php`. Run it with a minimal bootstrap that stubs `get_option`,
`__`, and `ABSPATH`, so no WordPress install is needed. Cover these cases:
- `+201012345678` → ok, `e164` `+201012345678`, country `eg`
- `01012345678` with hint `eg` → `+201012345678`
- `+1 202-555-0143` → ok, country `us`
- `+2010` → `invalid`
- a `+972…` number → `not_allowed`
- include mode `['sa']` with an Egyptian number → `not_allowed`
- exclude mode `['us']` with a US number → `not_allowed`
- empty input → `ok`, `empty`

Add `composer test`. Add `/tests`, `composer.*`, and `phpunit.xml*` to `.distignore` if they're missing.

## Acceptance criteria
- [ ] `composer install && composer run prefix && composer test` passes. Paste the output.
- [ ] `grep -rn "namespace libphonenumber" includes/vendor-prefixed | head -1` returns nothing. Everything is prefixed.
- [ ] The plugin still activates on PHP 7.4. `php -l` passes for our own files under 7.4 syntax, so no PHP 8 syntax is used
      outside `vendor-prefixed`. The vendor files are only `require`d behind the version check.
- [ ] Report the release zip size (`.distignore` applied). Target: under 3 MB.
- [ ] `php -l` is clean, there are no new front-end changes, and the version is unchanged (it gets bumped in 04c).
