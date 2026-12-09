<?php
/**
 * File containing the SevenxValkeyIntegrationTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

/**
 * Runs the operator against a real Valkey server and the real php-redis
 * extension. Skipped unless VALKEY_TEST_HOST is set (VALKEY_TEST_PORT
 * optional, default 6379) and the extension is loaded.
 */
class SevenxValkeyIntegrationTest extends TestCase
{
    /** @var string Prefix of every key this test touches. */
    private $prefix;

    /** @var Redis|null Separate connection for checks and clean-up. */
    private $admin;

    protected function setUp(): void
    {
        $host = getenv( 'VALKEY_TEST_HOST' );
        if ( $host === false || $host === '' )
            $this->markTestSkipped( 'VALKEY_TEST_HOST is not set.' );
        if ( !extension_loaded( 'redis' ) || method_exists( 'Redis', 'resetFake' ) )
            $this->markTestSkipped( 'The real php-redis extension is not loaded.' );

        $port = getenv( 'VALKEY_TEST_PORT' );
        $port = ( $port === false || $port === '' ) ? 6379 : (int)$port;

        eZINI::resetValues();
        eZDebug::resetErrors();
        sevenxValkey::resetForTests();
        sevenxValkeyLoadShippedSettings();
        $this->prefix = 'sevenxvalkeytest:' . bin2hex( random_bytes( 6 ) ) . ':';
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration',
                         array( 'host' => $host, 'port' => (string)$port, 'connectTimeout' => '2.5', 'readTimeout' => '2.0' ) );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'KeyPrefix', $this->prefix );

        $this->admin = new Redis( array( 'host' => $host, 'port' => $port, 'connectTimeout' => 2.5 ) );
    }

    protected function tearDown(): void
    {
        if ( $this->admin !== null )
        {
            foreach ( $this->admin->keys( $this->prefix . '*' ) as $key )
                $this->admin->del( $key );
            $this->admin->close();
        }
        eZINI::resetValues();
        eZDebug::resetErrors();
        sevenxValkey::resetForTests();
    }

    /**
     * Runs one command through the operator and returns what it produced.
     */
    private function execute( $function, $parameters = false )
    {
        $operator = new sevenxTemplateValkeyOperator();
        $value = 'untouched';
        $operator->modify( null, 'valkey', array(), '', '', $value,
                           array( 'function' => $function,
                                  'function_parameters' => $parameters,
                                  'function_output' => true ),
                           array() );
        return $value;
    }

    public function testSetAndGetUsePrefix()
    {
        $this->execute( 'set', array( 'a', 'hello' ) );
        $this->assertSame( array(), eZDebug::errors() );

        $this->assertSame( 'hello', $this->admin->get( $this->prefix . 'a' ) );
        $this->assertFalse( $this->admin->get( 'a' ) );
        $this->assertSame( 'hello', $this->execute( 'get', array( 'a' ) ) );
        $this->assertSame( array(), eZDebug::errors() );
    }

    public function testRefusedCommandNeverReachesServer()
    {
        $this->admin->set( $this->prefix . 'keep', 'x' );

        $value = $this->execute( 'flushall' );

        $this->assertSame( 'untouched', $value );
        $this->assertCount( 1, eZDebug::errors() );
        $this->assertStringContainsString( 'not allowed', eZDebug::errors()[0] );
        $this->assertSame( 'x', $this->admin->get( $this->prefix . 'keep' ) );
    }

    public function testErrorReplyYieldsFalse()
    {
        $this->execute( 'set', array( 'text', 'not a number' ) );
        $this->assertSame( array(), eZDebug::errors() );

        $value = $this->execute( 'incr', array( 'text' ) );

        // php-redis answers a server error reply with false instead of throwing.
        $this->assertFalse( $value );
        $this->assertSame( 'not a number', $this->admin->get( $this->prefix . 'text' ) );
    }

    public function testDelWithTwoKeysRoundTrip()
    {
        $this->execute( 'mset', array( 'k1', 'v1', 'k2', 'v2' ) );
        $this->assertSame( array(), eZDebug::errors() );
        $this->assertSame( 'v1', $this->admin->get( $this->prefix . 'k1' ) );
        $this->assertSame( 'v2', $this->admin->get( $this->prefix . 'k2' ) );

        $this->assertSame( 2, $this->execute( 'del', array( 'k1', 'k2' ) ) );
        $this->assertSame( array(), eZDebug::errors() );

        $this->assertFalse( $this->admin->get( $this->prefix . 'k1' ) );
        $this->assertFalse( $this->admin->get( $this->prefix . 'k2' ) );
        $this->assertSame( 0, $this->execute( 'exists', array( 'k1', 'k2' ) ) );
    }
}
