<?php
/**
 * sevenxValkeyConnection: settings (single, cluster, TLS, ACL user, password from the environment, the fallback to
 * the earlier keys), the down state after a failed connect, and error messages without the password. No server.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyConnectionLayerTest extends TestCase
{
    protected function setUp(): void
    {
        eZINI::resetValues();
        eZDebug::resetErrors();
        sevenxValkeyConnection::reset();
        sevenxValkeyConnection::$opener = null;
    }

    protected function tearDown(): void
    {
        eZINI::resetValues();
        sevenxValkeyConnection::reset();
        sevenxValkeyConnection::$opener = null;
        putenv( 'EXP_TEST_VALKEY_PASSWORD' );
    }

    private static function reader( array $values )
    {
        return function ( $section, $name, $default ) use ( $values ) {
            return isset( $values[$section][$name] ) ? $values[$section][$name] : $default;
        };
    }

    public function testDefaultsAreOneLocalServer()
    {
        $s = sevenxValkeyConnection::parse( self::reader( array() ), self::reader( array() ) );
        $this->assertSame( 'single', $s['mode'] );
        $this->assertSame( '127.0.0.1', $s['host'] );
        $this->assertSame( 6379, $s['port'] );
        $this->assertFalse( $s['tls'] );
        $this->assertSame( array(), $s['deprecated'] );
    }

    public function testClusterWithTlsUserAndPasswordFromTheEnvironment()
    {
        $s = sevenxValkeyConnection::parse( self::reader( array( 'ValkeySettings' => array(
            'Mode' => 'cluster', 'Seeds' => array( 'cache.serverless.euc1.cache.amazonaws.com', 'b:6380' ),
            'TLS' => 'enabled', 'Username' => 'exponential', 'PasswordEnvVar' => 'EXP_TEST_VALKEY_PASSWORD',
            'ConnectTimeout' => '0.5', 'ReadTimeout' => 'x',
        ) ) ), self::reader( array() ) );
        $this->assertSame( 'cluster', $s['mode'] );
        $this->assertSame( array( 'cache.serverless.euc1.cache.amazonaws.com:6379', 'b:6380' ), $s['seeds'] );
        $this->assertTrue( $s['tls'] );
        $this->assertSame( 0.5, $s['connect_timeout'] );
        $this->assertSame( 1.0, $s['read_timeout'], 'a value that is no number gives the default' );
        $this->assertSame( 'cluster tls://cache.serverless.euc1.cache.amazonaws.com:6379,b:6380', sevenxValkeyConnection::address( $s ) );

        $this->assertNull( sevenxValkeyConnection::password( $s ) );
        putenv( 'EXP_TEST_VALKEY_PASSWORD=s3cr3t-value' );
        $this->assertSame( 's3cr3t-value', sevenxValkeyConnection::password( $s ) );
    }

    public function testEarlierCacheKeysAreUsedWithADeprecationMark()
    {
        $s = sevenxValkeyConnection::parse( self::reader( array() ), self::reader( array( 'ValkeyCacheSettings' => array(
            'Host' => 'valkey.internal', 'Port' => '6380', 'Database' => '3', 'ReadHost' => 'replica', 'Persistent' => 'enabled',
        ) ) ) );
        $this->assertSame( 'valkey.internal', $s['host'] );
        $this->assertSame( 6380, $s['port'] );
        $this->assertSame( 3, $s['database'] );
        $this->assertSame( 'replica', $s['read_host'] );
        $this->assertTrue( $s['persistent'] );
        $this->assertSame( array( 'valkeycache.ini [ValkeyCacheSettings] Host' ), $s['deprecated'] );
        $this->assertSame( 'replica:6379', sevenxValkeyConnection::address( $s, 'read' ) );
    }

    public function testEarlierOperatorKeysAreUsedWithADeprecationMark()
    {
        $s = sevenxValkeyConnection::parse( self::reader( array( 'ValkeySettings' => array(
            'DatabaseConnectionConfiguration' => array( 'host' => 'op-host', 'port' => '6390', 'connectTimeout' => '2.5' ),
        ) ) ), self::reader( array() ) );
        $this->assertSame( 'op-host', $s['host'] );
        $this->assertSame( 6390, $s['port'] );
        $this->assertSame( 2.5, $s['connect_timeout'] );
        $this->assertSame( array( 'valkey.ini [ValkeySettings] DatabaseConnectionConfiguration' ), $s['deprecated'] );
    }

    public function testNewKeysWinOverTheEarlierOnes()
    {
        $s = sevenxValkeyConnection::parse( self::reader( array( 'ValkeySettings' => array( 'Host' => 'new-host' ) ) ),
                                            self::reader( array( 'ValkeyCacheSettings' => array( 'Host' => 'old-host' ) ) ) );
        $this->assertSame( 'new-host', $s['host'] );
        $this->assertSame( array(), $s['deprecated'] );
    }

    public function testAFailedConnectIsLoggedOnceWithoutThePasswordAndTheRoleStaysDown()
    {
        putenv( 'EXP_TEST_VALKEY_PASSWORD=very-secret-pw' );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'Host', 'unreachable' );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'PasswordEnvVar', 'EXP_TEST_VALKEY_PASSWORD' );
        $calls = 0;
        sevenxValkeyConnection::$opener = function ( $settings, $role ) use ( &$calls ) {
            $calls++;
            throw new RuntimeException( 'AUTH failed for very-secret-pw' );
        };
        $this->assertNull( sevenxValkeyConnection::shared() );
        $this->assertNull( sevenxValkeyConnection::shared() );
        $this->assertNull( sevenxValkeyConnection::open() );
        $this->assertSame( 1, $calls, 'one connect attempt per request' );
        $this->assertTrue( sevenxValkeyConnection::isDown() );
        $errors = implode( "\n", array_map( function ( $e ) { return is_array( $e ) ? implode( ' ', $e ) : (string)$e; }, eZDebug::errors() ) );
        $this->assertStringContainsString( 'unreachable:6379', $errors );
        $this->assertStringNotContainsString( 'very-secret-pw', $errors );
    }

    public function testSharedKeepsOneConnectionAndOpenMakesNewOnes()
    {
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'Host', 'h' );
        $made = 0;
        sevenxValkeyConnection::$opener = function ( $settings, $role ) use ( &$made ) {
            $made++;
            return new stdClass();
        };
        $a = sevenxValkeyConnection::shared();
        $this->assertSame( $a, sevenxValkeyConnection::shared() );
        $this->assertNotSame( $a, sevenxValkeyConnection::open() );
        $this->assertSame( 2, $made );
    }

    /**
     * Against a real server (VALKEY_TEST_HOST, optional VALKEY_TEST_USER and VALKEY_TEST_PASSWORD): connects with the
     * layer's settings, authenticates as the ACL user, writes and reads a key.
     */
    public function testRealServerWithUserAndPassword()
    {
        $host = getenv( 'VALKEY_TEST_HOST' );
        if ( !$host || !extension_loaded( 'redis' ) )
            $this->markTestSkipped( 'Needs VALKEY_TEST_HOST and the redis extension' );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'Host', $host );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'Port', getenv( 'VALKEY_TEST_PORT' ) ?: '6379' );
        if ( getenv( 'VALKEY_TEST_USER' ) )
            eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'Username', getenv( 'VALKEY_TEST_USER' ) );
        if ( getenv( 'VALKEY_TEST_PASSWORD' ) )
            eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'PasswordEnvVar', 'VALKEY_TEST_PASSWORD' );
        $redis = sevenxValkeyConnection::open();
        $this->assertNotNull( $redis, implode( "\n", array_map( 'json_encode', eZDebug::errors() ) ) );
        $key = 'exp-layer-test-' . bin2hex( random_bytes( 4 ) );
        $this->assertTrue( (bool)$redis->set( $key, 'v', array( 'ex' => 30 ) ) );
        $this->assertSame( 'v', $redis->get( $key ) );
        $redis->del( $key );
    }

    public function testOpenWithUsesTheGivenSettings()
    {
        $seen = null;
        sevenxValkeyConnection::$opener = function ( $settings, $role ) use ( &$seen ) {
            $seen = array( $settings['host'], $role );
            return new stdClass();
        };
        $settings = sevenxValkeyConnection::parse( function ( $s, $n, $d ) { return $n === 'Host' ? 'env-host' : $d; },
                                                   function ( $s, $n, $d ) { return $d; } );
        $this->assertNotNull( sevenxValkeyConnection::openWith( $settings, 'write' ) );
        $this->assertSame( array( 'env-host', 'write' ), $seen );
    }
}
