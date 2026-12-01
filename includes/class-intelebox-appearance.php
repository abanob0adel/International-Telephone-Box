<?php
/**
 * Appearance storage, sanitising and 1.4.x migration for International Telephone Box.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_Appearance
 *
 * One option, `intelebox_appearance`, sanitised on save and re-validated on
 * read so a bad stored value can never break the front end. Kept separate
 * from `intelebox_settings` so saving one tab never resets the other.
 */
class Intelebox_Appearance
{

    /**
     * Option name.
     */
    const OPTION_NAME = 'intelebox_appearance';

    /**
     * Settings API group.
     */
    const OPTION_GROUP = 'intelebox_appearance_group';

    /**
     * Allowed values for `display`.
     */
    const DISPLAY_MODES = array( 'flag_code', 'flag', 'code' );

    /**
     * Allowed values for `position`.
     */
    const POSITIONS = array( 'left', 'right' );

    /**
     * Allowed values for `list_width`.
     */
    const LIST_WIDTHS = array( 'auto', 'field' );

    /**
     * Allowed values for `mobile`.
     */
    const MOBILE_MODES = array( 'dropdown', 'fullscreen' );

    /**
     * Maximum `gap`, in px.
     */
    const MAX_GAP = 40;

    /**
     * Register the `intelebox_appearance` option in `intelebox_appearance_group`.
     *
     * Hooked on `admin_init`. No `default` is registered: get() merges over
     * defaults() and needs to know when the option is absent (1.4.x migration).
     */
    public static function register_settings()
    {
        register_setting(
            self::OPTION_GROUP,
            self::OPTION_NAME,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( self::class, 'sanitize' ),
                'show_in_rest'      => false,
            )
        );
    }

    /**
     * Defaults for every key.
     *
     * @return array
     */
    public static function defaults(): array
    {
        return array(
            // What the country box shows: flag + dial code, flag only, or dial code only.
            'display'    => 'flag_code',
            // Country box side, on every page (LTR or RTL).
            'position'   => 'left',
            // Extra space between the box and the number, in px, on top of what intl-tel-input reserves.
            'gap'        => 0,
            // Show the dropdown arrow.
            'arrow'      => true,
            // `matchDropdownWidth`: `auto` sizes the list to its contents, `field` matches the field width.
            'list_width' => 'auto',
            // `countrySearch`: show the search box in the country list.
            'search'     => true,
            // `countrySelectorMode`: `dropdown` inline list, `fullscreen` popup on small screens.
            'mobile'     => 'dropdown',
        );
    }

    /**
     * Read the stored option, merge over defaults and re-apply consistency rules.
     *
     * Migration from 1.4.x: when `intelebox_appearance` does not exist yet,
     * `intelebox_settings[rtl_layout]` (`left`/`right`, RTL pages only) moves
     * to `position`; a stored `rtl_layout` of `right` maps to `position=right`.
     *
     * @return array
     */
    public static function get(): array
    {
        $stored = get_option( self::OPTION_NAME, null );

        if ( null === $stored ) {
            // Option does not exist yet: carry over the 1.4.x RTL choice.
            $stored = array();

            $legacy = get_option( Intelebox_Settings::OPTION_NAME, array() );
            if ( is_array( $legacy )
                && isset( $legacy['rtl_layout'] )
                && 'right' === $legacy['rtl_layout']
            ) {
                $stored['position'] = 'right';
            }
        }

        if ( ! is_array( $stored ) ) {
            $stored = array();
        }

        $merged = array_merge( self::defaults(), $stored );

        return self::sanitize( $merged );
    }

    /**
     * Sanitize callback for `register_setting`, and the single source of truth
     * for validation. Unknown keys are dropped; bad values fall back to defaults.
     *
     * @param mixed $input Raw value.
     * @return array
     */
    public static function sanitize( $input ): array
    {
        $defaults = self::defaults();
        $input    = is_array( $input ) ? $input : array();

        return array(
            'display'    => self::sanitize_choice(
                array_key_exists( 'display', $input ) ? $input['display'] : null,
                self::DISPLAY_MODES,
                $defaults['display']
            ),
            'position'   => self::sanitize_choice(
                array_key_exists( 'position', $input ) ? $input['position'] : null,
                self::POSITIONS,
                $defaults['position']
            ),
            'gap'        => self::sanitize_gap(
                array_key_exists( 'gap', $input ) ? $input['gap'] : null,
                $defaults['gap']
            ),
            'arrow'      => self::sanitize_bool( $input, 'arrow', $defaults['arrow'] ),
            'list_width' => self::sanitize_choice(
                array_key_exists( 'list_width', $input ) ? $input['list_width'] : null,
                self::LIST_WIDTHS,
                $defaults['list_width']
            ),
            'search'     => self::sanitize_bool( $input, 'search', $defaults['search'] ),
            'mobile'     => self::sanitize_choice(
                array_key_exists( 'mobile', $input ) ? $input['mobile'] : null,
                self::MOBILE_MODES,
                $defaults['mobile']
            ),
        );
    }

    /**
     * Sanitize a string choice against an allow-list.
     *
     * @param mixed  $value   Raw value.
     * @param array  $allowed Allowed values.
     * @param string $default Fallback.
     * @return string
     */
    private static function sanitize_choice( $value, array $allowed, string $default ): string
    {
        if ( ! is_string( $value ) ) {
            return $default;
        }

        $value = strtolower( trim( $value ) );
        if ( ! in_array( $value, $allowed, true ) ) {
            return $default;
        }

        return $value;
    }

    /**
     * Sanitize `gap`: integer 0-40; anything invalid or out of range clamps back to range.
     *
     * @param mixed $value   Raw value.
     * @param int   $default Fallback when nothing usable is given.
     * @return int
     */
    private static function sanitize_gap( $value, int $default ): int
    {
        if ( is_bool( $value ) || null === $value || '' === $value ) {
            return $default;
        }

        if ( is_string( $value ) ) {
            $value = trim( $value );
            if ( ! is_numeric( $value ) ) {
                return $default;
            }
        }

        if ( ! is_numeric( $value ) ) {
            return $default;
        }

        $gap = (int) round( (float) $value );

        if ( $gap < 0 ) {
            return 0;
        }
        if ( $gap > self::MAX_GAP ) {
            return self::MAX_GAP;
        }

        return $gap;
    }

    /**
     * Sanitize a boolean coming from a checkbox or stored value.
     *
     * Submitted value wins; a key that is absent (e.g. not rendered) falls
     * back to the default. Forms render a hidden `0` next to each checkbox,
     * so an unchecked toggle still submits a value.
     *
     * @param array $input   Sanitizer input.
     * @param string $key    Settings key.
     * @param bool  $default Fallback when the key is absent.
     * @return bool
     */
    private static function sanitize_bool( array $input, string $key, bool $default ): bool
    {
        if ( ! array_key_exists( $key, $input ) || null === $input[ $key ] ) {
            return $default;
        }

        $value = $input[ $key ];
        if ( is_bool( $value ) ) {
            return $value;
        }
        if ( is_array( $value ) ) {
            return $default;
        }

        return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
    }
}
