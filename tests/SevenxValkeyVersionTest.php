<?php
/**
 * File containing the SevenxValkeyVersionTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyVersionTest extends TestCase
{
    protected function setUp(): void
    {
        sevenxValkeyRequireFakeRedis( $this );
        sevenxValkeyResetFakeRedis();
        eZINI::resetValues();
        eZDebug::resetErrors();
        sevenxValkey::resetVersionProvider();
        sevenxValkey::resetForTests();
    }

    protected function tearDown(): void
    {
        sevenxValkeyResetFakeRedis();
        eZINI::resetValues();
        eZDebug::resetErrors();
        sevenxValkey::resetVersionProvider();
        sevenxValkey::resetForTests();
    }

    private function fakeVersion( $version )
    {
        sevenxValkey::$versionProvider = function () use ( $version )
        {
            return $version;
        };
    }

    public static function supportedProvider()
    {
        return array(
            'minimum' => array( '6.0.0', true ),
            'patch release' => array( '6.0.2', true ),
            'major 10' => array( '10.0.0', true ),
            'major 10 string order' => array( '10.1.3', true ),
            'major 11' => array( '11.0.0', true ),
            'release candidate of 10' => array( '10.0.0RC1', true ),
            'current 6.3' => array( '6.3.0', true ),
            'major 7' => array( '7.0.0', true ),
            'major 9' => array( '9.9.9', true ),
            'release candidate of 6' => array( '6.0.0RC1', false ),
            '5.3.0' => array( '5.3.0', false ),
            'version 4' => array( '4.3.0', false ),
            'version 5' => array( '5.3.7', false ),
            'empty string' => array( '', false ),
            'extension missing' => array( false, false ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'supportedProvider' )]
    public function testIsSupported( $version, $expected )
    {
        $this->fakeVersion( $version );
        $this->assertSame( $expected, sevenxValkey::isSupported() );
    }

    public function testResetRestoresRealLookup()
    {
        $this->fakeVersion( '1.0.0' );
        sevenxValkey::resetVersionProvider();
        $this->assertNull( sevenxValkey::$versionProvider );
    }

    private function runOperator( &$value )
    {
        sevenxValkeyLoadShippedSettings();
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration',
                         array( 'host' => 'valkey.example', 'port' => 6380 ) );
        $operator = new sevenxTemplateValkeyOperator();
        $operator->modify( null, 'valkey', array(), '', '', $value,
                           array( 'function' => 'GET',
                                  'function_parameters' => array( 'key' ),
                                  'function_output' => true ),
                           null );
    }

    public function testOperatorRefusesOldExtension()
    {
        $this->fakeVersion( '5.3.7' );
        $value = 'untouched';
        $this->runOperator( $value );

        $this->assertSame( 'untouched', $value );
        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertSame( array(), Redis::$rawCommandLog );
        $errors = eZDebug::errors();
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( '6.0', $errors[0] );
    }

    public function testVersionIsDecidedWhenModifyRuns()
    {
        $this->fakeVersion( '6.0.2' );
        $operator = new sevenxTemplateValkeyOperator();
        $this->fakeVersion( '5.3.7' );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration', array() );
        $value = 'untouched';
        $operator->modify( null, 'valkey', array(), '', '', $value,
                           array( 'function' => 'GET', 'function_parameters' => array(), 'function_output' => true ),
                           null );
        $this->assertSame( 'untouched', $value );
        $this->assertSame( 0, Redis::$constructorCount );
    }

    public function testOperatorWorksWithVersionTenAndSix()
    {
        foreach ( array( '10.0.0', '6.0.2' ) as $version )
        {
            sevenxValkeyResetFakeRedis();
            eZDebug::resetErrors();
            sevenxValkey::resetForTests();
            $this->fakeVersion( $version );
            Redis::primeAnswer( 'GET', 'answer' );
            $value = 'before';
            $this->runOperator( $value );

            $this->assertSame( 'answer', $value, $version );
            $this->assertSame( 1, Redis::$constructorCount, $version );
            $this->assertSame( array( array( 'host' => 'valkey.example', 'port' => 6380 ) ),
                               Redis::$constructorLog, $version );
            $this->assertCount( 1, Redis::$rawCommandLog, $version );
            $this->assertSame( 'GET', Redis::$rawCommandLog[0]['command'], $version );
            $this->assertSame( array(), eZDebug::errors(), $version );
        }
    }
}
