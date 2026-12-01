<?php
/**
 * Tests for International_Telephone_Box\Intelebox_Appearance.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

final class AppearanceTest extends TestCase
{

    /**
     * Reset the in-memory options store before each test.
     */
    protected function setUp(): void
    {
        $GLOBALS['intelebox_test_options'] = array();
    }

    // ----------------------------------------------------------- defaults

    /**
     * Defaults match the documented keys and values.
     */
    public function testDefaults(): void
    {
        $this->assertSame(
            array(
                'display'    => 'flag_code',
                'position'   => 'left',
                'gap'        => 0,
                'arrow'      => true,
                'list_width' => 'auto',
                'search'     => true,
                'mobile'     => 'dropdown',
            ),
            Intelebox_Appearance::defaults()
        );
    }

    /**
     * sanitize() on empty / non-array input returns all defaults.
     */
    public function testSanitizeEmptyReturnsDefaults(): void
    {
        $this->assertSame( Intelebox_Appearance::defaults(), Intelebox_Appearance::sanitize( array() ) );
        $this->assertSame( Intelebox_Appearance::defaults(), Intelebox_Appearance::sanitize( null ) );
        $this->assertSame( Intelebox_Appearance::defaults(), Intelebox_Appearance::sanitize( 'nope' ) );
        $this->assertSame( Intelebox_Appearance::defaults(), Intelebox_Appearance::sanitize( array( 1, 2, 3 ) ) );
    }

    // ----------------------------------------------------------- display

    public function testDisplayValidValues(): void
    {
        foreach ( array( 'flag_code', 'flag', 'code' ) as $mode ) {
            $s = Intelebox_Appearance::sanitize( array( 'display' => $mode ) );
            $this->assertSame( $mode, $s['display'], "display=$mode" );
        }
    }

    public function testDisplayInvalidFallsBack(): void
    {
        $s = Intelebox_Appearance::sanitize( array( 'display' => 'nope' ) );
        $this->assertSame( 'flag_code', $s['display'] );

        $s = Intelebox_Appearance::sanitize( array( 'display' => 'FLAG' ) );
        // Case-insensitive matching is allowed; unknown still falls back.
        $this->assertContains( $s['display'], array( 'flag_code', 'flag' ) );

        $s = Intelebox_Appearance::sanitize( array( 'display' => array( 'x' ) ) );
        $this->assertSame( 'flag_code', $s['display'] );
    }

    // ---------------------------------------------------------- position

    public function testPositionValidValues(): void
    {
        $this->assertSame( 'left', Intelebox_Appearance::sanitize( array( 'position' => 'left' ) )['position'] );
        $this->assertSame( 'right', Intelebox_Appearance::sanitize( array( 'position' => 'right' ) )['position'] );
    }

    public function testPositionInvalidFallsBackToLeft(): void
    {
        $this->assertSame( 'left', Intelebox_Appearance::sanitize( array( 'position' => 'middle' ) )['position'] );
        $this->assertSame( 'left', Intelebox_Appearance::sanitize( array( 'position' => true ) )['position'] );
    }

    // --------------------------------------------------------------- gap

    public function testGapIntegerAndClamped(): void
    {
        $this->assertSame( 0, Intelebox_Appearance::sanitize( array( 'gap' => 0 ) )['gap'] );
        $this->assertSame( 12, Intelebox_Appearance::sanitize( array( 'gap' => 12 ) )['gap'] );
        $this->assertSame( 12, Intelebox_Appearance::sanitize( array( 'gap' => '12' ) )['gap'] );
        $this->assertSame( 40, Intelebox_Appearance::sanitize( array( 'gap' => 40 ) )['gap'] );
        $this->assertSame( 40, Intelebox_Appearance::sanitize( array( 'gap' => 999 ) )['gap'] );
        $this->assertSame( 0, Intelebox_Appearance::sanitize( array( 'gap' => -5 ) )['gap'] );
    }

    public function testGapInvalidFallsBackToZero(): void
    {
        $this->assertSame( 0, Intelebox_Appearance::sanitize( array( 'gap' => 'abc' ) )['gap'] );
        $this->assertSame( 0, Intelebox_Appearance::sanitize( array( 'gap' => '' ) )['gap'] );
        $this->assertSame( 0, Intelebox_Appearance::sanitize( array( 'gap' => null ) )['gap'] );
        $this->assertSame( 0, Intelebox_Appearance::sanitize( array( 'gap' => array( 5 ) ) )['gap'] );
    }

    // --------------------------------------------------- arrow / search

    public function testArrowAndSearchBooleans(): void
    {
        $this->assertTrue( Intelebox_Appearance::sanitize( array( 'arrow' => '1' ) )['arrow'] );
        $this->assertFalse( Intelebox_Appearance::sanitize( array( 'arrow' => '0' ) )['arrow'] );
        $this->assertFalse( Intelebox_Appearance::sanitize( array( 'arrow' => 'false' ) )['arrow'] );
        $this->assertTrue( Intelebox_Appearance::sanitize( array( 'arrow' => 'true' ) )['arrow'] );
        $this->assertTrue( Intelebox_Appearance::sanitize( array( 'arrow' => true ) )['arrow'] );
        $this->assertFalse( Intelebox_Appearance::sanitize( array( 'arrow' => false ) )['arrow'] );

        $this->assertTrue( Intelebox_Appearance::sanitize( array( 'search' => '1' ) )['search'] );
        $this->assertFalse( Intelebox_Appearance::sanitize( array( 'search' => '0' ) )['search'] );
        $this->assertFalse( Intelebox_Appearance::sanitize( array( 'search' => 'no' ) )['search'] );
    }

    public function testArrowAndSearchAbsentFallsBackToDefaultTrue(): void
    {
        $s = Intelebox_Appearance::sanitize( array() );
        $this->assertTrue( $s['arrow'] );
        $this->assertTrue( $s['search'] );
    }

    // ------------------------------------------------------ list_width

    public function testListWidthValidAndInvalid(): void
    {
        $this->assertSame( 'field', Intelebox_Appearance::sanitize( array( 'list_width' => 'field' ) )['list_width'] );
        $this->assertSame( 'auto', Intelebox_Appearance::sanitize( array( 'list_width' => 'auto' ) )['list_width'] );
        $this->assertSame( 'auto', Intelebox_Appearance::sanitize( array( 'list_width' => 'huge' ) )['list_width'] );
    }

    // ----------------------------------------------------------- mobile

    public function testMobileValidAndInvalid(): void
    {
        $this->assertSame( 'fullscreen', Intelebox_Appearance::sanitize( array( 'mobile' => 'fullscreen' ) )['mobile'] );
        $this->assertSame( 'dropdown', Intelebox_Appearance::sanitize( array( 'mobile' => 'dropdown' ) )['mobile'] );
        $this->assertSame( 'dropdown', Intelebox_Appearance::sanitize( array( 'mobile' => 'popup' ) )['mobile'] );
    }

    // -------------------------------------------------- unknown keys

    public function testUnknownKeysAreDropped(): void
    {
        $s = Intelebox_Appearance::sanitize(
            array(
                'display' => 'code',
                'evil'    => '<script>',
                'foo'     => 'bar',
            )
        );

        $this->assertSame(
            array( 'display', 'position', 'gap', 'arrow', 'list_width', 'search', 'mobile' ),
            array_keys( $s )
        );
        $this->assertSame( 'code', $s['display'] );
    }

    // -------------------------------------------------------------- get

    public function testGetMergesStoredOverDefaultsAndReSanitises(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_Appearance::OPTION_NAME ] = array(
            'display'    => 'flag',
            'gap'        => 999,       // out of range -> clamped
            'arrow'      => false,
            'bogus'      => 'x',
            'list_width' => 'nonsense', // invalid -> default
        );

        $a = Intelebox_Appearance::get();

        $this->assertSame( 'flag', $a['display'] );
        $this->assertSame( 40, $a['gap'] );
        $this->assertFalse( $a['arrow'] );
        $this->assertSame( 'auto', $a['list_width'] );
        $this->assertSame( 'left', $a['position'] );
        $this->assertSame( 'dropdown', $a['mobile'] );
        $this->assertArrayNotHasKey( 'bogus', $a );
    }

    public function testGetReturnsDefaultsWhenOptionMissing(): void
    {
        $this->assertSame( Intelebox_Appearance::defaults(), Intelebox_Appearance::get() );
    }

    // ------------------------------------------------------- migration

    /**
     * 1.4.x `intelebox_settings[rtl_layout]=right` moves to `position=right`
     * when `intelebox_appearance` does not exist yet.
     */
    public function testMigrationFromRtlLayoutRight(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_Settings::OPTION_NAME ] = array(
            'rtl_layout' => 'right',
        );

        $a = Intelebox_Appearance::get();
        $this->assertSame( 'right', $a['position'] );
    }

    public function testMigrationFromRtlLayoutLeftStaysLeft(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_Settings::OPTION_NAME ] = array(
            'rtl_layout' => 'left',
        );

        $this->assertSame( 'left', Intelebox_Appearance::get()['position'] );
    }

    public function testMigrationNotAppliedWhenAppearanceOptionExists(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_Settings::OPTION_NAME ] = array(
            'rtl_layout' => 'right',
        );
        // `intelebox_appearance` exists (even partial): legacy value is ignored.
        $GLOBALS['intelebox_test_options'][ Intelebox_Appearance::OPTION_NAME ] = array(
            'display' => 'code',
        );

        $a = Intelebox_Appearance::get();
        $this->assertSame( 'left', $a['position'] );
        $this->assertSame( 'code', $a['display'] );
    }

    public function testMigrationNotAppliedWhenNoLegacySetting(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_Settings::OPTION_NAME ] = array(
            'country_mode' => 'all',
        );

        $this->assertSame( 'left', Intelebox_Appearance::get()['position'] );
    }

    // --------------------------------- rtl_layout removed from Settings

    public function testRtlLayoutRemovedFromSettings(): void
    {
        $this->assertArrayNotHasKey( 'rtl_layout', Intelebox_Settings::defaults() );

        $sanitized = Intelebox_Settings::sanitize( array( 'rtl_layout' => 'right' ), false );
        $this->assertArrayNotHasKey( 'rtl_layout', $sanitized );

        // Old stored values are ignored.
        $GLOBALS['intelebox_test_options'][ Intelebox_Settings::OPTION_NAME ] = array(
            'rtl_layout' => 'right',
        );
        $this->assertArrayNotHasKey( 'rtl_layout', Intelebox_Settings::get() );
    }
}
