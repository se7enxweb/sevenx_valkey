<?php
/**
 * File containing the sevenxValkey class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

/*!
  \class sevenxValkey sevenxvalkey.php
  \brief Redis connection class for Valkey compatible servers

  Extends the php-redis Redis class with connection handling for the "valkey" template operator.
*/

class sevenxValkey extends Redis
{
    /**
     * Oldest php-redis release that accepts an options array in the
     * constructor, which this package relies on.
     */
    const MINIMUM_PHP_REDIS_VERSION = '6.0.0';

    /**
     * Test seam: a callable returning the php-redis version string (or false),
     * used instead of phpversion( 'redis' ) when set. Leave null in production.
     *
     * @var callable|null
     */
    public static $versionProvider = null;

    /**
     * Test only: removes the version provider, so that the real extension
     * version is read again.
     */
    public static function resetVersionProvider()
    {
        self::$versionProvider = null;
    }

    /**
     * The connection shared by everything in this request.
     *
     * @var sevenxValkey|null
     */
    private static $connection = null;

    /**
     * Set once a connect attempt has failed, so that the rest of the request
     * does not spend the connect timeout again.
     *
     * @var bool
     */
    private static $down = false;

    /**
     * Test only: forgets the shared connection and the failure flag.
     */
    public static function resetForTests()
    {
        self::$connection = null;
        self::$down = false;
    }

    /**
     * Gives up on the server for the rest of the request, for example after a
     * command left the connection closed.
     */
    public static function markDown()
    {
        self::$connection = null;
        self::$down = true;
    }

    /**
     * Returns the connection shared by the whole request, built from
     * valkey.ini on first use.
     *
     * After a failed connect an error is logged once and null is returned
     * for the rest of the request, without another connect attempt.
     *
     * @return sevenxValkey|null
     */
    public static function connection()
    {
        if ( self::$connection !== null )
            return self::$connection;
        if ( self::$down )
            return null;

        // #16915: with the connection layer's settings (Host, Seeds or Mode in [ValkeySettings]) the operator uses the
        // shared connection of sevenxValkeyConnection: TLS, ACL user, password from the environment, cluster mode
        if ( self::usesConnectionLayer() )
        {
            $connection = sevenxValkeyConnection::shared( 'write' );
            if ( $connection === null )
                self::$down = true;
            return $connection;
        }

        try
        {
            $ini = eZINI::instance( 'valkey.ini' );
            $configuration = (array) $ini->variable( 'ValkeySettings', 'DatabaseConnectionConfiguration' );
            if ( isset( $configuration['port'] ) )
                $configuration['port'] = (int) $configuration['port'];
            foreach ( array( 'connectTimeout', 'readTimeout' ) as $key )
            {
                if ( isset( $configuration[$key] ) )
                    $configuration[$key] = (float) $configuration[$key];
            }

            // php-redis 6 may connect in the constructor or lazily, so the
            // constructor sits inside the guard as well.
            self::$connection = new self( $configuration );
        }
        catch ( \Throwable $e )
        {
            self::$down = true;
            self::$connection = null;
            eZDebug::writeError( 'Cannot connect to the valkey server: ' . $e->getMessage(), __METHOD__ );
        }

        return self::$connection;
    }

    /**
     * Whether valkey.ini [ValkeySettings] has a key of the connection layer (Host, Seeds, Mode).
     *
     * @return bool
     */
    public static function usesConnectionLayer()
    {
        if ( !class_exists( 'sevenxValkeyConnection' ) )
            return false;
        $ini = eZINI::instance( 'valkey.ini' );
        foreach ( array( 'Host', 'Seeds', 'Mode' ) as $name )
        {
            if ( $ini->hasVariable( 'ValkeySettings', $name ) && $ini->variable( 'ValkeySettings', $name ) )
                return true;
        }
        return false;
    }

    /**
     * Whether the installed php-redis extension is new enough (6.0 or newer).
     *
     * @return bool
     */
    public static function isSupported()
    {
        $version = self::$versionProvider !== null
            ? call_user_func( self::$versionProvider )
            : phpversion( 'redis' );

        return version_compare( (string) $version, self::MINIMUM_PHP_REDIS_VERSION, '>=' );
    }

    /**
     * Initializes the valkey / redis class.
     *
     * @param array $configuration php-redis connection options (php-redis 6 or newer)
     */
    public function __construct( $configuration = array() )
    {
        parent::__construct( $configuration );
    }
}

?>