<?php
/**
 * File containing the SevenxValkeyOperatorAllowListTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class SevenxValkeyOperatorAllowListTest extends TestCase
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

    private function runOperator( $function, $parameters = false )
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

    private function addAllowedCommand( $name, $mode )
    {
        $allowed = eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'AllowedCommands' );
        $allowed[$name] = $mode;
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'AllowedCommands', $allowed );
    }

    public function testShippedSettingsContainAllowList()
    {
        $allowed = eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'AllowedCommands' );
        $this->assertIsArray( $allowed );
        $this->assertSame( 'first', $allowed['get'] );
        $this->assertSame( 'pairs', $allowed['mset'] );
        $this->assertSame( 'all', $allowed['del'] );
        $this->assertSame( 'none', $allowed['ping'] );
        $this->assertTrue( eZINI::instance( 'valkey.ini' )->hasVariable( 'ValkeySettings', 'KeyPrefix' ) );
    }

    public static function caseProvider()
    {
        return array(
            'upper' => array( 'GET' ),
            'lower' => array( 'get' ),
            'mixed' => array( 'Get' ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'caseProvider' )]
    public function testAllowedCommandIsSentInAnyCase( $command )
    {
        Redis::primeAnswer( 'GET', 'value' );
        $this->assertSame( 'value', $this->runOperator( $command, array( 'counter' ) ) );
        $this->assertSame( array( array( 'command' => $command, 'args' => array( 'counter' ) ) ),
                           Redis::$rawCommandLog );
        $this->assertSame( array(), eZDebug::errors() );
    }

    public static function refusedProvider()
    {
        return array(
            'flushall' => array( 'flushall', false ),
            'config' => array( 'config', array( 'SET', 'requirepass', 'secret-argument' ) ),
            'eval' => array( 'eval', array( 'return 1', '0' ) ),
            'keys' => array( 'keys', array( '*' ) ),
            'scan' => array( 'scan', array( '0' ) ),
            'script' => array( 'script', array( 'FLUSH' ) ),
            'module' => array( 'module', array( 'LOAD', '/tmp/x.so' ) ),
            'shutdown' => array( 'shutdown', false ),
            'upper case' => array( 'FLUSHDB', false ),
            'command with space' => array( 'get counter', false ),
            'empty' => array( '', false ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'refusedProvider' )]
    public function testRefusedCommandNeverConnects( $command, $parameters )
    {
        $this->assertSame( 'before', $this->runOperator( $command, $parameters ) );

        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertSame( array(), Redis::$rawCommandLog );
        $errors = eZDebug::errors();
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( "'$command'", $errors[0] );
        if ( is_array( $parameters ) )
        {
            foreach ( $parameters as $parameter )
            {
                $this->assertStringNotContainsString( $parameter, $errors[0] );
            }
        }
    }

    public function testCommandAddedByAdministratorIsSent()
    {
        $this->runOperator( 'object', array( 'encoding', 'counter' ) );
        $this->assertSame( 0, Redis::$constructorCount );

        eZDebug::resetErrors();
        $this->addAllowedCommand( 'object', 'first' );
        $this->runOperator( 'OBJECT', array( 'encoding', 'counter' ) );

        $this->assertSame( 1, Redis::$constructorCount );
        $this->assertSame( 'OBJECT', Redis::$rawCommandLog[0]['command'] );
        $this->assertSame( array(), eZDebug::errors() );
    }

    public function testAdministratorEntryIsComparedWithoutCase()
    {
        $this->addAllowedCommand( 'Object', 'FIRST' );
        $this->assertSame( 'first', sevenxTemplateValkeyOperator::commandKeyMode( 'object' ) );
    }

    public function testInvalidModeRefusesCommand()
    {
        $this->addAllowedCommand( 'object', 'everything' );
        $this->runOperator( 'object', array( 'encoding', 'counter' ) );

        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertSame( array(), Redis::$rawCommandLog );
        $this->assertCount( 1, eZDebug::errors() );
        $this->assertNull( sevenxTemplateValkeyOperator::commandKeyMode( 'object' ) );
    }

    public function testMissingSettingRefusesEverything()
    {
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'AllowedCommands', false );
        $this->runOperator( 'get', array( 'counter' ) );

        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertCount( 1, eZDebug::errors() );
    }

    public function testUnsetSettingIsLoggedOnce()
    {
        eZINI::resetValues();
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'DatabaseConnectionConfiguration',
                         array( 'host' => 'valkey.example', 'port' => '6379' ) );

        $this->runOperator( 'get', array( 'counter' ) );

        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertCount( 1, eZDebug::errors() );
        $this->assertStringContainsString( 'not allowed', eZDebug::errors()[0] );
    }

    public function testKeyModesOfShippedList()
    {
        $this->assertSame( 'first', sevenxTemplateValkeyOperator::commandKeyMode( 'HSET' ) );
        $this->assertSame( 'all', sevenxTemplateValkeyOperator::commandKeyMode( 'mget' ) );
        $this->assertSame( 'pairs', sevenxTemplateValkeyOperator::commandKeyMode( 'MSet' ) );
        $this->assertSame( 'none', sevenxTemplateValkeyOperator::commandKeyMode( 'ping' ) );
        $this->assertNull( sevenxTemplateValkeyOperator::commandKeyMode( 'flushall' ) );
        $this->assertNull( sevenxTemplateValkeyOperator::commandKeyMode( array( 'get' ) ) );
    }
}
