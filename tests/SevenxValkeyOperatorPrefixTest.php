<?php
/**
 * File containing the SevenxValkeyOperatorPrefixTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyOperatorPrefixTest extends TestCase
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

    private function setPrefix( $prefix )
    {
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'KeyPrefix', $prefix );
    }

    /**
     * Runs the operator and returns the single command the fake server received.
     */
    private function sent( $function, $parameters = false )
    {
        $operator = new sevenxTemplateValkeyOperator();
        $value = 'before';
        $operator->modify( null, 'valkey', array(), '', '', $value,
                           array( 'function' => $function,
                                  'function_parameters' => $parameters,
                                  'function_output' => true ),
                           array() );
        $this->assertSame( array(), eZDebug::errors() );
        $this->assertCount( 1, Redis::$rawCommandLog );
        return Redis::$rawCommandLog[0];
    }

    public function testShippedPrefixIsEmpty()
    {
        $this->assertSame( '', eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'KeyPrefix' ) );
        $this->assertSame( array( 'command' => 'set', 'args' => array( 'counter', '5' ) ),
                           $this->sent( 'set', array( 'counter', '5' ) ) );
    }

    public function testSingleKeyIsPrefixedButNotTheValue()
    {
        $this->setPrefix( 'site1:' );
        $this->assertSame( array( 'command' => 'set', 'args' => array( 'site1:counter', '5' ) ),
                           $this->sent( 'set', array( 'counter', '5' ) ) );
    }

    public function testAllArgumentsArePrefixed()
    {
        $this->setPrefix( 'site1:' );
        $this->assertSame( array( 'command' => 'del', 'args' => array( 'site1:a', 'site1:b' ) ),
                           $this->sent( 'del', array( 'a', 'b' ) ) );
    }

    public function testPairsPrefixEveryOtherArgument()
    {
        $this->setPrefix( 'p:' );
        $this->assertSame( array( 'command' => 'MSET', 'args' => array( 'p:a', '1', 'p:b', '2' ) ),
                           $this->sent( 'MSET', array( 'a', '1', 'b', '2' ) ) );
    }

    public function testModeNoneLeavesArgumentsUnchanged()
    {
        $this->setPrefix( 'p:' );
        $this->assertSame( array( 'command' => 'PING', 'args' => array( 'x' ) ),
                           $this->sent( 'PING', array( 'x' ) ) );
    }

    public function testCommandNameIsNeverPrefixed()
    {
        $this->setPrefix( 'p:' );
        $this->assertSame( 'get', $this->sent( 'get', array( 'k' ) )['command'] );
    }

    public function testFirstModeWithoutArgumentsSendsNothingExtra()
    {
        $this->setPrefix( 'p:' );
        $this->assertSame( array( 'command' => 'get', 'args' => array() ),
                           $this->sent( 'get', false ) );
    }

    public static function firstOnlyProvider()
    {
        return array(
            'hset' => array( 'hset', array( 'h', 'field', 'value' ), array( 'p:h', 'field', 'value' ) ),
            'lrange' => array( 'lrange', array( 'list', '0', '-1' ), array( 'p:list', '0', '-1' ) ),
            'numeric value' => array( 'set', array( '42', '7' ), array( 'p:42', '7' ) ),
            'integer parameters' => array( 'incrby', array( 'n', 3 ), array( 'p:n', '3' ) ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'firstOnlyProvider' )]
    public function testFirstModePrefixesOnlyTheFirstArgument( $command, $parameters, $expected )
    {
        $this->setPrefix( 'p:' );
        $this->assertSame( $expected, $this->sent( $command, $parameters )['args'] );
    }

    public function testSingleScalarParameterIsPrefixed()
    {
        $this->setPrefix( 'p:' );
        $this->assertSame( array( 'p:counter' ), $this->sent( 'get', 'counter' )['args'] );
    }

    public static function nonStringPrefixProvider()
    {
        return array(
            'array' => array( array( 'p:' ) ),
            'false' => array( false ),
            'null' => array( null ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'nonStringPrefixProvider' )]
    public function testNonStringPrefixCountsAsEmpty( $prefix )
    {
        $this->setPrefix( $prefix );
        $this->assertSame( array( 'a', '1', 'b', '2' ), $this->sent( 'mset', array( 'a', '1', 'b', '2' ) )['args'] );
    }

    public function testUnsetPrefixCountsAsEmptyWithoutLogging()
    {
        eZINI::resetValues();
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration',
                         array( 'host' => 'valkey.example', 'port' => '6379' ) );
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'AllowedCommands', array( 'set' => 'first' ) );

        $this->assertSame( array( 'k', 'v' ), $this->sent( 'set', array( 'k', 'v' ) )['args'] );
    }

    public function testNumericPrefixIsUsedAsString()
    {
        $this->setPrefix( 7 );
        $this->assertSame( array( '7k', 'v' ), $this->sent( 'set', array( 'k', 'v' ) )['args'] );
    }
}
