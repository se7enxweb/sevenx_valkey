<?php
/**
 * File containing the SevenxValkeyConnectionTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        sevenxValkeyRequireFakeRedis( $this );
        $this->resetAll();
    }

    protected function tearDown(): void
    {
        $this->resetAll();
    }

    private function resetAll()
    {
        sevenxValkeyResetFakeRedis();
        eZINI::resetValues();
        eZDebug::resetErrors();
        sevenxValkey::resetVersionProvider();
        sevenxValkey::resetForTests();
    }

    private function configure( array $configuration )
    {
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration', $configuration );
    }

    public function testFiveCallsOpenOneConnection()
    {
        $this->configure( array( 'host' => 'valkey.example', 'port' => '6379' ) );

        $first = sevenxValkey::connection();
        for ( $i = 0; $i < 4; $i++ )
        {
            $this->assertSame( $first, sevenxValkey::connection() );
        }

        $this->assertInstanceOf( 'sevenxValkey', $first );
        $this->assertSame( 1, Redis::$constructorCount );
        $this->assertSame( array(), eZDebug::errors() );
    }

    public function testFailedConnectIsLoggedOnceAndRemembered()
    {
        $this->configure( array( 'host' => 'valkey.example', 'port' => '6379' ) );
        Redis::$connectException = new RedisException( 'connection refused' );

        for ( $i = 0; $i < 20; $i++ )
        {
            $this->assertNull( sevenxValkey::connection() );
        }

        $this->assertSame( 1, Redis::$constructorCount );
        $this->assertCount( 1, eZDebug::errors() );
    }

    public function testResetForTestsAllowsNewAttempt()
    {
        $this->configure( array( 'host' => 'valkey.example' ) );
        Redis::$connectException = new RedisException( 'connection refused' );
        $this->assertNull( sevenxValkey::connection() );

        Redis::$connectException = null;
        sevenxValkey::resetForTests();
        $this->assertInstanceOf( 'sevenxValkey', sevenxValkey::connection() );
        $this->assertSame( 2, Redis::$constructorCount );
    }

    public function testIniValuesAreCast()
    {
        $this->configure( array( 'host' => 'valkey.example', 'port' => '6379',
                                 'connectTimeout' => '2.5', 'readTimeout' => '2' ) );
        sevenxValkey::connection();

        $options = Redis::$constructorLog[0];
        $this->assertSame( 'valkey.example', $options['host'] );
        $this->assertSame( 6379, $options['port'] );
        $this->assertSame( 2.5, $options['connectTimeout'] );
        $this->assertSame( 2.0, $options['readTimeout'] );
    }

    public function testMissingKeysAreNotInvented()
    {
        $this->configure( array( 'host' => 'valkey.example' ) );
        sevenxValkey::connection();

        $this->assertSame( array( array( 'host' => 'valkey.example' ) ), Redis::$constructorLog );
    }
}
