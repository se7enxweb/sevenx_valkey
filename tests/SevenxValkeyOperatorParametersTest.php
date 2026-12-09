<?php
/**
 * File containing the SevenxValkeyOperatorParametersTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyOperatorParametersTest extends TestCase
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

    private function runOperator( $function, $parameters )
    {
        $operator = new sevenxTemplateValkeyOperator();
        $value = 'before';
        $operator->modify( null, 'valkey', array(), '', '', $value,
                           array( 'function' => $function,
                                  'function_parameters' => $parameters,
                                  'function_output' => true ),
                           array() );
        return $value;
    }

    public function testNoParametersSendsBareCommand()
    {
        Redis::primeAnswer( 'ping', 'PONG' );
        $this->assertSame( 'PONG', $this->runOperator( 'ping', false ) );
        $this->assertSame( array( array( 'command' => 'ping', 'args' => array() ) ), Redis::$rawCommandLog );
    }

    public function testNullIsNoParameters()
    {
        $this->runOperator( 'ping', null );
        $this->assertSame( array(), Redis::$rawCommandLog[0]['args'] );
    }

    public function testScalarIsOneArgument()
    {
        $this->runOperator( 'get', 'counter' );
        $this->assertSame( array( 'command' => 'get', 'args' => array( 'counter' ) ), Redis::$rawCommandLog[0] );
    }

    public function testListValuesAreCastToStrings()
    {
        $this->runOperator( 'mget', array( 1, 2 ) );
        $this->assertSame( array( '1', '2' ), Redis::$rawCommandLog[0]['args'] );
    }

    public function testHashKeysAreIgnored()
    {
        $this->runOperator( 'set', array( 'x' => 'k', 'y' => 'v' ) );
        $this->assertSame( array( 'k', 'v' ), Redis::$rawCommandLog[0]['args'] );
        $this->assertSame( array( 0, 1 ), array_keys( Redis::$rawCommandLog[0]['args'] ) );
    }
}
