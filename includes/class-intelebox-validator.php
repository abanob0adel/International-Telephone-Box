<?php
/**
 * Server-side phone number validator for International Telephone Box.
 *
 * Answers one question for any integration: "Is this number valid, and is its
 * country allowed by the site's settings?"
 *
 * The third-party library (libphonenumber-lite) is bundled, namespaced under
 * `International_Telephone_Box\Vendor`, and shipped in `includes/vendor-prefixed`.
 * It needs PHP 8.1. This plugin still supports PHP 7.4, so the library is only
 * loaded when `version_compare( PHP_VERSION, '8.1', '>=' )`. On older PHP, or if
 * the library cannot be loaded, every check returns `ok=true` with
 * `code='unavailable'` so behaviour matches the browser-only 1.3.1 baseline.
 * Nothing fatals, and no admin notice is shown here.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use International_Telephone_Box\Vendor\libphonenumber\PhoneNumberFormat;
use International_Telephone_Box\Vendor\libphonenumber\PhoneNumberUtil;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_Validator
 *
 * PHP 7.4 compatible. No syntax from PHP 8.0+ is used in this file.
 */
class Intelebox_Validator
{

    /**
     * Minimum PHP version required to load the bundled libphonenumber library.
     */
    const MIN_PHP = '8.1';

    /**
     * Country code for Israel; always disallowed.
     */
    const EXCLUDED_REGION = 'il';

    /**
     * Dial code for Israel; always disallowed.
     */
    const EXCLUDED_DIAL_CODE = 972;

    /**
     * Result of `load_library()`, cached.
     *
     * @var bool|null
     */
    private static $library_loaded = null;

    /**
     * Check whether a number is valid and its country is allowed.
     *
     * @param string $raw          What the visitor submitted (any format).
     * @param string $country_hint ISO2 to parse national numbers with (e.g. billing country). Optional.
     * @return array{ ok: bool, e164: string, country: string, code: string }
     *   code: '' | 'empty' | 'invalid' | 'not_allowed' | 'unavailable'
     */
    public static function check( string $raw, string $country_hint = '' ): array
    {
        // Trim the input. Whether a field is required is the form's job, not ours.
        $raw = trim( $raw );

        // An empty value is valid here; emptiness is the form's responsibility.
        if ( '' === $raw ) {
            return array(
                'ok'      => true,
                'e164'    => '',
                'country' => '',
                'code'    => 'empty',
            );
        }

        // PHP < 8.1, or the library cannot be loaded: don't touch the number.
        if ( ! self::is_available() ) {
            return array(
                'ok'      => true,
                'e164'    => $raw,
                'country' => '',
                'code'    => 'unavailable',
            );
        }

        $util    = PhoneNumberUtil::getInstance();
        $invalid = array(
            'ok'      => false,
            'e164'    => '',
            'country' => '',
            'code'    => 'invalid',
        );

        // "00" is the international call prefix across the Middle East and Europe;
        // treat it like "+" so it parses without a country hint.
        if ( '00' === substr( $raw, 0, 2 ) ) {
            $raw = '+' . substr( $raw, 2 );
        }

        // Parse as international if it starts with '+', otherwise with the hint.
        if ( '+' === substr( $raw, 0, 1 ) ) {
            $region = PhoneNumberUtil::UNKNOWN_REGION;
        } else {
            $hint   = self::sanitize_hint( $country_hint );
            $region = '' !== $hint ? $hint : PhoneNumberUtil::UNKNOWN_REGION;
        }

        try {
            $number = $util->parse( $raw, $region );
        } catch ( \Throwable $e ) {
            // Unparseable input (NumberParseException).
            return $invalid;
        }

        $country   = strtolower( (string) $util->getRegionCodeForNumber( $number ) );
        $dial_code = (int) $number->getCountryCode();
        $valid     = $util->isValidNumber( $number );

        // Israel (`il` / `+972`) stays excluded. This is intentional.
        if ( self::EXCLUDED_REGION === $country || self::EXCLUDED_DIAL_CODE === $dial_code ) {
            return array(
                'ok'      => false,
                'e164'    => '',
                'country' => $country,
                'code'    => 'not_allowed',
            );
        }

        // `isValidNumber()`, not `isPossibleNumber()`.
        if ( ! $valid ) {
            return $invalid;
        }

        // The number's region must be in the offered set from `Intelebox_Settings::get()`.
        if ( ! self::is_allowed( $country ) ) {
            return array(
                'ok'      => false,
                'e164'    => '',
                'country' => $country,
                'code'    => 'not_allowed',
            );
        }

        return array(
            'ok'      => true,
            'e164'    => $util->format( $number, PhoneNumberFormat::E164 ),
            'country' => $country,
            'code'    => '',
        );
    }

    /**
     * Translatable, user-facing message for a result `code`.
     *
     * Never names any specific country.
     *
     * @param string $code One of '' | 'empty' | 'invalid' | 'not_allowed' | 'unavailable'.
     * @return string
     */
    public static function message( string $code ): string
    {
        // Literal strings, so translation tools can extract them.
        switch ( $code ) {
            case 'invalid':
                return __( 'Please enter a valid phone number.', 'international-telephone-box' );
            case 'not_allowed':
                return __( 'Phone numbers from this country are not accepted.', 'international-telephone-box' );
            default:
                return '';
        }
    }

    /**
     * Whether server-side validation is available on this PHP version with a loadable library.
     *
     * @return bool
     */
    public static function is_available(): bool
    {
        return self::load_library();
    }

    /**
     * Load the prefixed libphonenumber library once, only on PHP >= 8.1.
     *
     * Vendored files are `require`d only behind the version check, so nothing
     * is loaded (and nothing fatals) on older PHP.
     *
     * @return bool
     */
    private static function load_library(): bool
    {
        if ( null !== self::$library_loaded ) {
            return self::$library_loaded;
        }

        self::$library_loaded = false;

        // The library needs PHP 8.1. The plugin still supports PHP 7.4.
        if ( version_compare( PHP_VERSION, self::MIN_PHP, '>=' ) !== true ) {
            return false;
        }

        $autoload = __DIR__ . '/vendor-prefixed/autoload.php';
        if ( ! is_file( $autoload ) ) {
            return false;
        }

        try {
            require_once $autoload;
        } catch ( \Throwable $e ) {
            return false;
        }

        if ( ! class_exists( PhoneNumberUtil::class ) ) {
            return false;
        }

        try {
            PhoneNumberUtil::getInstance();
        } catch ( \Throwable $e ) {
            return false;
        }

        self::$library_loaded = true;

        return true;
    }

    /**
     * Sanitize a country hint to an upper-case two-letter ISO2 code, or ''.
     *
     * @param string $hint Raw hint.
     * @return string
     */
    private static function sanitize_hint( string $hint ): string
    {
        $hint = strtoupper( trim( $hint ) );

        if ( 1 !== preg_match( '/^[A-Z]{2}$/', $hint ) ) {
            return '';
        }

        return $hint;
    }

    /**
     * Whether a lower-case region code is in the offered set from `Intelebox_Settings::get()`.
     *
     * `include` / `exclude` modes are applied by `Intelebox_Settings`; `il` is never offered.
     *
     * @param string $region Lower-case region code from `getRegionCodeForNumber`.
     * @return bool
     */
    private static function is_allowed( string $region ): bool
    {
        if ( '' === $region ) {
            return false;
        }

        // `get()` returns sanitized settings, so no re-validation is needed here.
        $settings = Intelebox_Settings::get();

        return in_array(
            $region,
            Intelebox_Settings::offered( $settings['country_mode'], $settings['countries'] ),
            true
        );
    }
}
