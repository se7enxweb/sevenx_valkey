<?php
/**
 * Test bootstrap: doubles for the Redis extension and the kernel classes
 * the package touches, so the suite runs without a Redis/Valkey server.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

if ( !class_exists( 'RedisException', false ) )
{
    class RedisException extends Exception
    {
    }
}

if ( !class_exists( 'Redis', false ) )
{
    /**
     * Fake of the phpredis class. It records what the code under test does and
     * answers from primed values.
     *
     * The extension version cannot be faked from here, because
     * phpversion('redis') is a native call. Tests set
     * sevenxValkey::$versionProvider instead and call
     * sevenxValkey::resetVersionProvider() when they are done.
     */
    class Redis
    {
        /** @var array[] Options passed to each constructor call. */
        public static $constructorLog = array();

        /** @var int Number of constructor calls. */
        public static $constructorCount = 0;

        /** @var array[] Each entry: array( 'command' => string, 'args' => array ). */
        public static $rawCommandLog = array();

        /** @var array Answers for rawCommand(), keyed by upper-case command; used in order. */
        public static $answers = array();

        /** @var RedisException|null Thrown by the constructor and by connect(). */
        public static $connectException = null;

        /** @var array Exceptions thrown by rawCommand(), keyed by upper-case command. */
        public static $commandExceptions = array();

        /** @var array Error replies of rawCommand(), keyed by upper-case command. */
        public static $errorReplies = array();

        /**
         * @var string|null Last error reply, as php-redis keeps it: it stays
         * set across later commands until clearLastError() is called.
         */
        public static $lastError = null;

        public static function resetFake()
        {
            self::$constructorLog = array();
            self::$constructorCount = 0;
            self::$rawCommandLog = array();
            self::$answers = array();
            self::$connectException = null;
            self::$commandExceptions = array();
            self::$errorReplies = array();
            self::$lastError = null;
            self::$connected = true;
        }

        /**
         * Queues an answer for the next rawCommand() call of $command.
         */
        public static function primeAnswer( $command, $answer )
        {
            self::$answers[strtoupper( $command )][] = $answer;
        }

        /**
         * Makes rawCommand() throw for $command.
         */
        public static function primeCommandException( $command, RedisException $exception )
        {
            self::$commandExceptions[strtoupper( $command )] = $exception;
        }

        /**
         * Makes rawCommand() answer $command with an error reply: like
         * php-redis it returns false and keeps $message as the last error.
         */
        public static function primeErrorReply( $command, $message )
        {
            self::$errorReplies[strtoupper( $command )] = $message;
        }

        public function getLastError()
        {
            return self::$lastError;
        }

        public function clearLastError()
        {
            self::$lastError = null;
            return true;
        }

        public function __construct( $options = null )
        {
            self::$constructorCount++;
            self::$constructorLog[] = $options;
            if ( self::$connectException !== null )
                throw self::$connectException;
        }

        public function connect( $host = null, $port = 6379, $timeout = 0.0 )
        {
            if ( self::$connectException !== null )
                throw self::$connectException;
            return true;
        }

        /** @var bool Answer of isConnected(). */
        public static $connected = true;

        public function isConnected()
        {
            return self::$connected;
        }

        public function close()
        {
            return true;
        }

        public function ping( $message = null )
        {
            return true;
        }

        public function rawCommand( $command, ...$args )
        {
            self::$rawCommandLog[] = array( 'command' => $command, 'args' => $args );
            $key = strtoupper( $command );
            if ( isset( self::$commandExceptions[$key] ) )
                throw self::$commandExceptions[$key];
            if ( isset( self::$errorReplies[$key] ) )
            {
                self::$lastError = self::$errorReplies[$key];
                return false;
            }
            if ( !empty( self::$answers[$key] ) )
                return array_shift( self::$answers[$key] );
            return true;
        }
    }
}

if ( !class_exists( 'eZINI', false ) )
{
    /**
     * Minimal INI double with settable values per file, section and key.
     */
    class eZINI
    {
        /** @var array file => section => key => value */
        public static $values = array();

        public static function resetValues()
        {
            self::$values = array();
        }

        public static function setValue( $file, $section, $key, $value )
        {
            self::$values[$file][$section][$key] = $value;
        }

        public static function instance( $file = 'site.ini' )
        {
            return new self( $file );
        }

        protected $file;

        public function __construct( $file = 'site.ini' )
        {
            $this->file = $file;
        }

        public function hasVariable( $section, $key )
        {
            return isset( self::$values[$this->file][$section] )
                && array_key_exists( $key, self::$values[$this->file][$section] );
        }

        /**
         * Like the kernel, a missing setting reads as false and writes an
         * error to the debug log.
         */
        public function variable( $section, $key )
        {
            if ( !$this->hasVariable( $section, $key ) )
            {
                eZDebug::writeError( "Undefined variable: '$key' in group '$section'" );
                return false;
            }
            return self::$values[$this->file][$section][$key];
        }
    }
}

if ( !class_exists( 'eZDebug', false ) )
{
    /**
     * Minimal debug double that collects error messages.
     */
    class eZDebug
    {
        /** @var string[] */
        private static $errors = array();

        public static function writeError( $string, $label = '', $backgroundClass = '' )
        {
            self::$errors[] = (string)$string;
        }

        public static function errors()
        {
            return self::$errors;
        }

        public static function resetErrors()
        {
            self::$errors = array();
        }
    }
}

/**
 * Primes the eZINI double with the settings this package ships, so tests run
 * against the real defaults rather than a copy of them.
 *
 * Understands the subset of the INI syntax the shipped file uses: sections,
 * "Key=value", "Key[]" (empty array), "Key[]=value" and "Key[name]=value".
 *
 * @param string $file INI file name below settings/, without ".append.php".
 */
function sevenxValkeyLoadShippedSettings( $file = 'valkey.ini' )
{
    $path = __DIR__ . '/../settings/' . $file . '.append.php';
    $text = file_get_contents( $path );
    if ( $text === false )
        throw new RuntimeException( "Cannot read $path" );

    $values = array();
    $section = null;
    foreach ( preg_split( '/\R/', $text ) as $line )
    {
        $line = trim( $line );
        if ( $line === '' || $line[0] === '#' || strpos( $line, '<?php' ) === 0 || strpos( $line, '*/' ) === 0 )
            continue;
        if ( preg_match( '/^\[(.+)\]$/', $line, $match ) )
        {
            $section = $match[1];
            continue;
        }
        if ( $section === null )
            continue;
        if ( preg_match( '/^([A-Za-z0-9_]+)\[\]$/', $line, $match ) )
        {
            $values[$section][$match[1]] = array();
        }
        elseif ( preg_match( '/^([A-Za-z0-9_]+)\[([^\]]*)\]=(.*)$/', $line, $match ) )
        {
            if ( $match[2] === '' )
                $values[$section][$match[1]][] = $match[3];
            else
                $values[$section][$match[1]][$match[2]] = $match[3];
        }
        elseif ( preg_match( '/^([A-Za-z0-9_]+)=(.*)$/', $line, $match ) )
        {
            $values[$section][$match[1]] = $match[2];
        }
    }

    foreach ( $values as $sectionName => $variables )
    {
        foreach ( $variables as $key => $value )
        {
            eZINI::setValue( $file, $sectionName, $key, $value );
        }
    }
}

/**
 * Skips a test that relies on the Redis fake when the real php-redis class is
 * loaded instead (the fake is only defined if the real class is absent).
 *
 * @param \PHPUnit\Framework\TestCase $test
 */
function sevenxValkeyRequireFakeRedis( $test )
{
    if ( !method_exists( 'Redis', 'resetFake' ) )
        $test->markTestSkipped( 'Needs the Redis fake, but the real php-redis extension is loaded.' );
}

/**
 * Resets the Redis fake; does nothing when the real class is loaded.
 */
function sevenxValkeyResetFakeRedis()
{
    if ( method_exists( 'Redis', 'resetFake' ) )
        Redis::resetFake();
}

require_once __DIR__ . '/../classes/sevenxvalkey.php';
require_once __DIR__ . '/../classes/sevenxvalkeyconnection.php';
require_once __DIR__ . '/../autoloads/sevenxtemplatevalkeyoperator.php';
