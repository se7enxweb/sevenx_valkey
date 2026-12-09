<?php
/**
 * File containing the SevenxValkeyOperatorFailureTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyOperatorFailureTest extends TestCase
{
    protected function setUp(): void
    {
        sevenxValkeyRequireFakeRedis( $this );
        $this->resetAll();
        sevenxValkey::$versionProvider = function ()
        {
            return '6.0.2';
        };
        sevenxValkeyLoadShippedSettings();
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration',
                         array( 'host' => 'valkey.example', 'port' => '6379' ) );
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

    /**
     * Runs the operator once and returns the resulting input value.
     */
    private function callOperator( $function, $parameters = false, $output = true, $input = 'before' )
    {
        $operator = new sevenxTemplateValkeyOperator();
        $operator->modify( null, 'valkey', array(), '', '', $input,
                           array( 'function' => $function,
                                  'function_parameters' => $parameters,
                                  'function_output' => $output ),
                           array() );
        return $input;
    }

    public function testThrownCommandFailureYieldsNullAndNamesOnlyTheCommand()
    {
        Redis::primeCommandException( 'get', new RedisException( 'read error on connection for secret-key' ) );

        $this->assertNull( $this->callOperator( 'get', array( 'secret-key' ) ) );

        $errors = eZDebug::errors();
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( 'get', $errors[0] );
        $this->assertStringNotContainsString( 'secret-key', $errors[0] );
    }

    public function testNextCallIsStillSentAfterAFailure()
    {
        Redis::primeCommandException( 'get', new RedisException( 'timeout' ) );
        $this->callOperator( 'get', array( 'a' ) );

        Redis::primeAnswer( 'set', 'OK' );
        $this->assertSame( 'OK', $this->callOperator( 'set', array( 'a', '1' ) ) );
        $this->assertCount( 2, Redis::$rawCommandLog );
        $this->assertSame( 1, Redis::$constructorCount );
    }

    public function testClosedConnectionAfterFailureIsRememberedAsDown()
    {
        Redis::$connected = false;
        Redis::primeCommandException( 'get', new RedisException( 'went away' ) );
        $this->callOperator( 'get', array( 'a' ) );
        $this->callOperator( 'get', array( 'b' ) );

        $this->assertCount( 1, Redis::$rawCommandLog );
        $this->assertSame( 1, Redis::$constructorCount );
    }

    public function testCommandNameInLogIsShortened()
    {
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'AllowedCommands',
                         array( str_repeat( 'x', 300 ) => 'none' ) );
        Redis::primeCommandException( str_repeat( 'x', 300 ), new RedisException( 'boom' ) );

        $this->callOperator( str_repeat( 'x', 300 ) );

        $error = eZDebug::errors()[0];
        $this->assertStringContainsString( "'" . str_repeat( 'x', 40 ) . "'", $error );
        $this->assertStringNotContainsString( str_repeat( 'x', 41 ), $error );
    }

    public function testFalseAnswerIsAResultNotAFailure()
    {
        Redis::primeAnswer( 'get', false );

        $this->assertFalse( $this->callOperator( 'get', array( 'missing' ) ) );
        $this->assertSame( array(), eZDebug::errors() );
    }

    public function testTwentyCallsWithFailedConnectConstructOnceAndLogOnce()
    {
        Redis::$connectException = new RedisException( 'Connection refused' );

        for ( $i = 0; $i < 20; $i++ )
            $this->callOperator( 'get', array( 'a' ) );

        $this->assertSame( 1, Redis::$constructorCount );
        $this->assertCount( 1, eZDebug::errors() );
        $this->assertSame( array(), Redis::$rawCommandLog );
    }

    public function testOutputOffLeavesInputValueUnchanged()
    {
        Redis::primeAnswer( 'set', 'OK' );

        $this->assertSame( 'before', $this->callOperator( 'set', array( 'a', '1' ), false ) );
        $this->assertSame( array( array( 'command' => 'set', 'args' => array( 'a', '1' ) ) ), Redis::$rawCommandLog );
    }

    public function testOutputOnReturnsTheServerAnswer()
    {
        Redis::primeAnswer( 'set', 'OK' );

        $this->assertSame( 'OK', $this->callOperator( 'set', array( 'a', '1' ) ) );
    }

    public function testFailureWithOutputOffLeavesInputValueUnchanged()
    {
        Redis::primeCommandException( 'set', new RedisException( 'timeout' ) );

        $this->assertSame( 'before', $this->callOperator( 'set', array( 'a', '1' ), false ) );
        $this->assertCount( 1, eZDebug::errors() );
    }
}
