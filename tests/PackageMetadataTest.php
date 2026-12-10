<?php
/**
 * File containing the PackageMetadataTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class PackageMetadataTest extends TestCase
{
    private static function root()
    {
        return dirname( __DIR__ );
    }

    public function testInfoClassIsNamedAfterTheExtension()
    {
        require_once self::root() . '/ezinfo.php';
        $this->assertTrue( class_exists( 'sevenx_valkeyInfo', false ) );
        $this->assertArrayHasKey( 'Version', sevenx_valkeyInfo::info() );
    }

    public function testVersionIsTheSameEverywhere()
    {
        require_once self::root() . '/ezinfo.php';
        $info = sevenx_valkeyInfo::info();
        $xml = simplexml_load_file( self::root() . '/extension.xml' );
        $readme = file_get_contents( self::root() . '/README.md' );

        $this->assertSame( (string)$xml->metadata->version, $info['Version'] );
        $this->assertStringContainsString( 'Version: ' . $info['Version'], $readme );
    }

    public function testComposerMetadata()
    {
        $composer = json_decode( file_get_contents( self::root() . '/composer.json' ), true );

        $this->assertArrayNotHasKey( 'minimum-stability', $composer );
        $this->assertSame( '>=6.0', $composer['require']['ext-redis'] );
        $this->assertSame( array( 'classes/', 'autoloads/' ), $composer['autoload']['classmap'] );
    }
}
