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

    public function testScalarListValuesOfEveryTypeAreSent()
    {
        $this->runOperator( 'mget', array( null, true, false, 1.5, 'x' ) );
        $this->assertSame( array( '', '1', '', '1.5', 'x' ), Redis::$rawCommandLog[0]['args'] );
        $this->assertSame( array(), eZDebug::errors() );
    }

    public static function nonScalarProvider()
    {
        $stringable = new class
        {
            public function __toString(): string
            {
                return 'secret-value';
            }
        };
        return array(
            'object' => array( new stdClass() ),
            'stringable object' => array( $stringable ),
            'object in list' => array( array( 'a', new stdClass() ) ),
            'stringable in list' => array( array( 'a', $stringable ) ),
            'nested list' => array( array( 'a', array( 'secret-value' ) ) ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'nonScalarProvider' )]
    public function testNonScalarParameterIsRefusedBeforeConnecting( $parameters )
    {
        $this->assertFalse( $this->runOperator( 'set', $parameters ) );

        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertSame( array(), Redis::$rawCommandLog );
        $errors = eZDebug::errors();
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( "'set'", $errors[0] );
        $this->assertStringNotContainsString( 'secret', $errors[0] );
    }

    public function testNonScalarParameterWithOutputOffLeavesInputValueUnchanged()
    {
        $operator = new sevenxTemplateValkeyOperator();
        $value = 'before';
        $operator->modify( null, 'valkey', array(), '', '', $value,
                           array( 'function' => 'set',
                                  'function_parameters' => array( 'a', array( 'b' ) ),
                                  'function_output' => false ),
                           array() );

        $this->assertSame( 'before', $value );
        $this->assertCount( 1, eZDebug::errors() );
    }

    public function testHashKeysAreIgnored()
    {
        $this->runOperator( 'set', array( 'x' => 'k', 'y' => 'v' ) );
        $this->assertSame( array( 'k', 'v' ), Redis::$rawCommandLog[0]['args'] );
        $this->assertSame( array( 0, 1 ), array_keys( Redis::$rawCommandLog[0]['args'] ) );
    }
}
