<?php
/**
 * Tests for the WooCommerce keys in International_Telephone_Box\Intelebox_Settings.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

final class WooCommerceSettingsTest extends TestCase
{

    /**
     * Reset the in-memory options store before each test.
     */
    protected function setUp(): void
    {
        $GLOBALS['intelebox_test_options'] = array();
    }

    /**
     * The three WooCommerce keys default to true.
     */
    public function testWooCommerceDefaultsAreTrue(): void
    {
        $defaults = Intelebox_Settings::defaults();

        $this->assertTrue( $defaults['wc_validate'] );
        $this->assertTrue( $defaults['wc_sync_country'] );
        $this->assertTrue( $defaults['wc_shipping_phone'] );

        $sanitized = Intelebox_Settings::sanitize( array(), false );
        $this->assertTrue( $sanitized['wc_validate'] );
        $this->assertTrue( $sanitized['wc_sync_country'] );
        $this->assertTrue( $sanitized['wc_shipping_phone'] );
    }

    /**
     * Submitted values are sanitized to booleans.
     */
    public function testWooCommerceKeysAreSanitized(): void
    {
        $sanitized = Intelebox_Settings::sanitize(
            array(
                'wc_validate'       => '0',
                'wc_sync_country'   => '1',
                'wc_shipping_phone' => 'yes',
            ),
            false
        );

        $this->assertFalse( $sanitized['wc_validate'] );
        $this->assertTrue( $sanitized['wc_sync_country'] );
        $this->assertTrue( $sanitized['wc_shipping_phone'] );
    }

    /**
     * A key absent from input keeps its stored value (section not rendered).
     */
    public function testAbsentKeyPreservesStoredValue(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_Settings::OPTION_NAME ] = array(
            'wc_validate'       => false,
            'wc_sync_country'   => false,
            'wc_shipping_phone' => false,
        );

        // Input omits every WooCommerce key (e.g. WooCommerce inactive).
        $sanitized = Intelebox_Settings::sanitize( array( 'country_mode' => 'all' ), false );

        $this->assertFalse( $sanitized['wc_validate'] );
        $this->assertFalse( $sanitized['wc_sync_country'] );
        $this->assertFalse( $sanitized['wc_shipping_phone'] );
    }

    /**
     * `get()` exposes the WooCommerce keys merged over defaults.
     */
    public function testGetIncludesWooCommerceKeys(): void
    {
        $settings = Intelebox_Settings::get();

        $this->assertTrue( $settings['wc_validate'] );
        $this->assertTrue( $settings['wc_sync_country'] );
        $this->assertTrue( $settings['wc_shipping_phone'] );
    }
}
