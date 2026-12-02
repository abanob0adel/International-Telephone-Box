<?php
/**
 * Tests for when the WordPress.org review request is shown.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

final class ReviewNoticeTest extends TestCase
{

    const DAY = 86400;
    const NOW = 1800000000;

    public function testHiddenBeforeInstallTimeIsKnown(): void
    {
        $this->assertFalse( Intelebox_Review_Notice::should_show( false, '', self::NOW ) );
        $this->assertFalse( Intelebox_Review_Notice::should_show( '', '', self::NOW ) );
        $this->assertFalse( Intelebox_Review_Notice::should_show( 0, '', self::NOW ) );
    }

    public function testHiddenBeforeFourteenDays(): void
    {
        $this->assertFalse( Intelebox_Review_Notice::should_show( self::NOW, '', self::NOW ) );
        $this->assertFalse( Intelebox_Review_Notice::should_show( self::NOW - 13 * self::DAY, '', self::NOW ) );
        $this->assertFalse( Intelebox_Review_Notice::should_show( self::NOW - 14 * self::DAY + 1, '', self::NOW ) );
    }

    public function testShownAfterFourteenDays(): void
    {
        $this->assertTrue( Intelebox_Review_Notice::should_show( self::NOW - 14 * self::DAY, '', self::NOW ) );
        // get_option() returns stored integers as strings.
        $this->assertTrue( Intelebox_Review_Notice::should_show( (string) ( self::NOW - 90 * self::DAY ), '', self::NOW ) );
    }

    public function testHiddenForGoodOnceDismissed(): void
    {
        $this->assertFalse( Intelebox_Review_Notice::should_show( self::NOW - 400 * self::DAY, 'dismissed', self::NOW ) );
    }

    public function testHiddenWhileSnoozedAndShownAfter(): void
    {
        $installed = self::NOW - 20 * self::DAY;
        $until     = (string) ( self::NOW + 30 * self::DAY );

        $this->assertFalse( Intelebox_Review_Notice::should_show( $installed, $until, self::NOW ) );
        $this->assertFalse( Intelebox_Review_Notice::should_show( $installed, $until, self::NOW + 30 * self::DAY - 1 ) );
        $this->assertTrue( Intelebox_Review_Notice::should_show( $installed, $until, self::NOW + 30 * self::DAY ) );
    }

    public function testUnknownStateDoesNotHide(): void
    {
        $this->assertTrue( Intelebox_Review_Notice::should_show( self::NOW - 20 * self::DAY, 'something-else', self::NOW ) );
    }
}
