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
            // Aliases and spellings of refused commands are refused as well.
            'mixed case flushall' => array( 'FlushAll', false ),
            'flushdb lower case' => array( 'flushdb', false ),
            'evalsha' => array( 'EVALSHA', array( 'abc', '0' ) ),
            'eval_ro' => array( 'eval_ro', array( 'return 1', '0' ) ),
            'fcall' => array( 'fcall', array( 'secret-function', '0' ) ),
            'function' => array( 'function', array( 'FLUSH' ) ),
            'debug' => array( 'debug', array( 'SLEEP', '10' ) ),
            'acl' => array( 'acl', array( 'SETUSER', 'x' ) ),
            'client' => array( 'client', array( 'KILL', 'TYPE', 'normal' ) ),
            'replicaof' => array( 'replicaof', array( 'evil.example', '6379' ) ),
            'slaveof' => array( 'SLAVEOF', array( 'evil.example', '6379' ) ),
            'migrate' => array( 'migrate', array( 'other-host.example', '6379', 'secret-key', '0', '1000' ) ),
            'sort' => array( 'sort', array( 'secret-key', 'STORE', 'other-key' ) ),
            'rename' => array( 'rename', array( 'secret-old', 'secret-new' ) ),
            'select' => array( 'select', array( '1' ) ),
            'multi word config get' => array( 'config get', array( 'requirepass' ) ),
            'multi word client list' => array( 'CLIENT LIST', false ),
            'allowed name with trailing space' => array( 'get ', array( 'counter' ) ),
            'allowed name with line break' => array( "get\n", array( 'counter' ) ),
            'allowed name with nul byte' => array( "get\0", array( 'counter' ) ),
            'allowed name with tab' => array( "\tget", array( 'counter' ) ),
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
        $this->assertStringContainsString( "'" . sevenxTemplateValkeyOperator::logName( $command ) . "'", $errors[0] );
        $this->assertStringNotContainsString( "\n", $errors[0] );
        $this->assertStringNotContainsString( "\0", $errors[0] );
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

    public static function logNameProvider()
    {
        return array(
            'plain' => array( 'get', 'get' ),
            'case kept' => array( 'FlushAll', 'FlushAll' ),
            'line break' => array( "get\nX-Injected: 1", 'get?X-Injected:?1' ),
            'markup' => array( '<script>alert(1)</script>', '?script?alert(1)?/script?' ),
            'quotes and ampersand' => array( "a'b\"c&d", 'a?b?c?d' ),
            'multibyte' => array( "g\xc3\xa9t", 'g??t' ),
            'cut to 40' => array( str_repeat( 'x', 100 ), str_repeat( 'x', 40 ) ),
            'array' => array( array( 'get' ), 'array' ),
            'null' => array( null, 'NULL' ),
            'number' => array( 12, 'integer' ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'logNameProvider' )]
    public function testLogNameIsSafe( $command, $expected )
    {
        $this->assertSame( $expected, sevenxTemplateValkeyOperator::logName( $command ) );
    }

    public function testRefusalOfInjectedNameLogsOneSafeLine()
    {
        $this->runOperator( "flushall\r\n<b>x</b>", false );

        $errors = eZDebug::errors();
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( "'flushall???b?x?/b?'", $errors[0] );
        $this->assertDoesNotMatchRegularExpression( '/[\r\n<>]/', $errors[0] );
        $this->assertSame( 0, Redis::$constructorCount );
    }

    public function testDefaultCommandCanBeRemovedByOverride()
    {
        // settings/override: AllowedCommands[del]=  (empty mode) takes a default out.
        $this->addAllowedCommand( 'del', '' );
        $this->runOperator( 'del', array( 'counter' ) );

        $this->assertSame( 0, Redis::$constructorCount );
        $this->assertCount( 1, eZDebug::errors() );
        $this->assertNull( sevenxTemplateValkeyOperator::commandKeyMode( 'DEL' ) );
        $this->assertSame( 'first', sevenxTemplateValkeyOperator::commandKeyMode( 'get' ) );
    }

    public function testOverrideStartingWithEmptyArrayReplacesDefaults()
    {
        // settings/override: "AllowedCommands[]" first, then only the wanted lines.
        eZINI::setValue( 'valkey.ini', 'ValkeySettings', 'AllowedCommands', array( 'get' => 'first' ) );

        $this->assertSame( 'first', sevenxTemplateValkeyOperator::commandKeyMode( 'get' ) );
        $this->assertNull( sevenxTemplateValkeyOperator::commandKeyMode( 'set' ) );
    }

    public function testShippedListHasSixtyValidEntries()
    {
        $allowed = eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'AllowedCommands' );
        $this->assertCount( 60, $allowed );
        foreach ( $allowed as $name => $mode )
        {
            $this->assertIsString( $name );
            $this->assertMatchesRegularExpression( '/^[a-z]+$/', $name, 'one lower-case word per entry' );
            $this->assertContains( $mode, sevenxTemplateValkeyOperator::KEY_MODES, "mode of $name" );
        }
    }

    public function testShippedListHoldsNoServerWideOrScriptingCommand()
    {
        $forbidden = array( 'flushall', 'flushdb', 'config', 'eval', 'evalsha', 'eval_ro', 'evalsha_ro',
                            'script', 'function', 'fcall', 'fcall_ro', 'keys', 'scan', 'module', 'shutdown',
                            'debug', 'acl', 'auth', 'client', 'replicaof', 'slaveof', 'sync', 'psync',
                            'migrate', 'restore', 'dump', 'sort', 'rename', 'renamenx', 'move', 'copy',
                            'select', 'swapdb', 'save', 'bgsave', 'bgrewriteaof', 'monitor', 'subscribe',
                            'psubscribe', 'publish', 'cluster', 'failover', 'lastsave', 'info', 'dbsize',
                            'randomkey', 'object', 'wait', 'multi', 'exec', 'watch', 'blpop', 'brpop',
                            'lmove', 'blmove', 'zunionstore', 'zinterstore', 'sinterstore', 'sunionstore',
                            'sdiffstore', 'smove', 'rpoplpush', 'brpoplpush' );
        $allowed = array_keys( eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'AllowedCommands' ) );
        $this->assertSame( array(), array_values( array_intersect( $forbidden, $allowed ) ) );
    }

    public function testEveryShippedCommandIsDocumentedInTheSettingsFile()
    {
        $text = file_get_contents( __DIR__ . '/../settings/valkey.ini.append.php' );
        $allowed = eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'AllowedCommands' );
        foreach ( array_keys( $allowed ) as $name )
        {
            $this->assertMatchesRegularExpression( '/^# ' . preg_quote( $name, '/' ) . ': \S/m', $text,
                                                   "valkey.ini documents $name" );
        }
    }
}
