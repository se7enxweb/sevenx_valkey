<?php
/**
 * File containing the sevenxValkeyConnection class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @version //autogentag//
 * @package sevenx_valkey
 */

/**
 * The one connection layer of the Valkey extensions: the "valkey" template operator and sevenx_valkey_cache open
 * their connections here instead of with their own new Redis(). It speaks to one server (Mode=single, with an
 * optional read replica) or to a cluster (Mode=cluster, RedisCluster), with TLS, an ACL user and a password taken
 * from the environment or the kernel's secret store, never from an INI value. Managed services such as ElastiCache
 * Serverless for Valkey need all three: TLS, cluster mode and authentication.
 *
 *   valkey.ini
 *   [ValkeySettings]
 *   Mode=cluster
 *   Seeds[]=my-cache.serverless.euc1.cache.amazonaws.com:6379
 *   TLS=enabled
 *   Username=exponential
 *   PasswordEnvVar=VALKEY_PASSWORD
 *
 * open( $role ) makes a new connection (a consumer that sets its own options, such as a serializer, owns it);
 * shared( $role ) keeps one per request for consumers that set none. After a failed connect the role is marked down
 * for the rest of the request, so a missing server costs one connect timeout, and the error is logged once with the
 * server's address and never the password.
 *
 * Settings without Mode/Seeds/Host fall back to the earlier keys: valkey.ini DatabaseConnectionConfiguration (the
 * operator) and valkeycache.ini [ValkeyCacheSettings] Host/Port/Database/ReadHost/ReadPort/Persistent (the cache),
 * with a deprecation notice. Redmine #16915 (add-valkey-cache-serverless, D1).
 *
 * @since 1.0.7
 * @package sevenx_valkey
 */
class sevenxValkeyConnection
{
    /** @var array role => connection, of shared() */
    private static $shared = array();

    /** @var array role => true after a failed connect in this request */
    private static $down = array();

    /** @var array|null the settings of this request */
    private static $settings = null;

    /** @var bool whether the deprecation notice was written */
    private static $noticed = false;

    /**
     * Test seam: a callable( array $settings, string $role ) returning a connection, used instead of opening one.
     * @var callable|null
     */
    public static $opener = null;

    /** Forgets connections, settings and failure marks (tests, a worker between requests) */
    public static function reset()
    {
        self::$shared = array();
        self::$down = array();
        self::$settings = null;
        self::$noticed = false;
    }

    /**
     * The settings of valkey.ini [ValkeySettings], with the fallbacks, typed.
     *
     * @return array
     */
    public static function settings()
    {
        if ( self::$settings === null )
            self::$settings = self::parse( self::iniReader( 'valkey.ini' ), self::iniReader( 'valkeycache.ini' ) );
        return self::$settings;
    }

    /**
     * A function( $section, $name, $default ) reading an INI file, or one that gives the defaults without eZINI.
     *
     * @param string $file
     * @return callable
     */
    private static function iniReader( $file )
    {
        if ( !class_exists( 'eZINI' ) )
            return function ( $section, $name, $default ) { return $default; };
        $ini = eZINI::instance( $file );
        return function ( $section, $name, $default ) use ( $ini ) {
            return $ini->hasVariable( $section, $name ) ? $ini->variable( $section, $name ) : $default;
        };
    }

    /**
     * Builds the settings from two INI readers (valkey.ini and valkeycache.ini). Pure: no connection, no global.
     *
     * @param callable $valkey function( $section, $name, $default )
     * @param callable $cache function( $section, $name, $default )
     * @return array mode, seeds (host:port list), host, port, database, persistent, tls, tls_ca_file, username,
     *               password_env, password_secret, connect_timeout, read_timeout, read_host, read_port, deprecated
     */
    public static function parse( $valkey, $cache )
    {
        $s = function ( $name, $default = '' ) use ( $valkey ) {
            $value = $valkey( 'ValkeySettings', $name, $default );
            return is_array( $value ) ? $value : trim( (string)$value );
        };
        $on = function ( $value ) {
            return in_array( strtolower( (string)$value ), array( 'enabled', 'true', '1', 'yes' ), true );
        };
        $settings = array(
            'mode' => strtolower( $s( 'Mode', 'single' ) ) === 'cluster' ? 'cluster' : 'single',
            'seeds' => array(),
            'host' => $s( 'Host', '' ),
            'port' => (int)$s( 'Port', '6379' ),
            'database' => (int)$s( 'Database', '0' ),
            'persistent' => $on( $s( 'Persistent', 'disabled' ) ),
            'tls' => $on( $s( 'TLS', 'disabled' ) ),
            'tls_ca_file' => $s( 'TLSCAFile', '' ),
            'username' => $s( 'Username', '' ),
            'password_env' => $s( 'PasswordEnvVar', '' ),
            'password_secret' => $s( 'PasswordSecret', '' ),
            'connect_timeout' => self::seconds( $s( 'ConnectTimeout', '' ), 1.0 ),
            'read_timeout' => self::seconds( $s( 'ReadTimeout', '' ), 1.0 ),
            'read_host' => $s( 'ReadHost', '' ),
            'read_port' => (int)$s( 'ReadPort', '6379' ),
            'deprecated' => array(),
        );
        foreach ( (array)$s( 'Seeds', array() ) as $seed )
        {
            $seed = trim( (string)$seed );
            if ( $seed !== '' )
                $settings['seeds'][] = strpos( $seed, ':' ) === false ? "$seed:6379" : $seed;
        }

        if ( $settings['host'] === '' && !$settings['seeds'] )
        {
            // the earlier keys: the operator's DatabaseConnectionConfiguration, then the cache's own
            $old = (array)$valkey( 'ValkeySettings', 'DatabaseConnectionConfiguration', array() );
            $cacheHost = trim( (string)$cache( 'ValkeyCacheSettings', 'Host', '' ) );
            if ( $cacheHost !== '' )
            {
                $settings['host'] = $cacheHost;
                $settings['port'] = (int)$cache( 'ValkeyCacheSettings', 'Port', 6379 );
                $settings['database'] = (int)$cache( 'ValkeyCacheSettings', 'Database', 0 );
                $settings['persistent'] = $on( $cache( 'ValkeyCacheSettings', 'Persistent', 'disabled' ) );
                $settings['read_host'] = trim( (string)$cache( 'ValkeyCacheSettings', 'ReadHost', '' ) );
                $settings['read_port'] = (int)$cache( 'ValkeyCacheSettings', 'ReadPort', 6379 );
                $settings['connect_timeout'] = self::seconds( $cache( 'ValkeyCacheSettings', 'ConnectTimeout', '' ), $settings['connect_timeout'] );
                $settings['read_timeout'] = self::seconds( $cache( 'ValkeyCacheSettings', 'ReadTimeout', '' ), $settings['read_timeout'] );
                $settings['deprecated'][] = 'valkeycache.ini [ValkeyCacheSettings] Host';
            }
            elseif ( !empty( $old['host'] ) )
            {
                $settings['host'] = trim( (string)$old['host'] );
                $settings['port'] = isset( $old['port'] ) ? (int)$old['port'] : 6379;
                $settings['connect_timeout'] = self::seconds( isset( $old['connectTimeout'] ) ? $old['connectTimeout'] : '', $settings['connect_timeout'] );
                $settings['read_timeout'] = self::seconds( isset( $old['readTimeout'] ) ? $old['readTimeout'] : '', $settings['read_timeout'] );
                $settings['deprecated'][] = 'valkey.ini [ValkeySettings] DatabaseConnectionConfiguration';
            }
            else
            {
                $settings['host'] = '127.0.0.1';
            }
        }
        if ( $settings['mode'] === 'cluster' && !$settings['seeds'] && $settings['host'] !== '' )
            $settings['seeds'][] = $settings['host'] . ':' . $settings['port'];
        if ( $settings['port'] <= 0 )
            $settings['port'] = 6379;
        return $settings;
    }

    /** @return float a positive number of seconds, else the default */
    private static function seconds( $value, $default )
    {
        if ( is_array( $value ) )
            $value = reset( $value );
        return is_numeric( $value ) && (float)$value > 0 ? (float)$value : (float)$default;
    }

    /**
     * The password: the environment variable of PasswordEnvVar, else the secret of PasswordSecret (expSecrets: env:<VAR>
     * or a stored secret), else none.
     *
     * @param array $settings
     * @return string|null
     */
    public static function password( array $settings )
    {
        if ( $settings['password_env'] !== '' )
        {
            $value = getenv( $settings['password_env'] );
            if ( $value !== false && $value !== '' )
                return (string)$value;
        }
        if ( $settings['password_secret'] !== '' && class_exists( 'expSecrets' ) )
        {
            $value = expSecrets::get( $settings['password_secret'] );
            if ( $value !== null && $value !== '' )
                return (string)$value;
        }
        return null;
    }

    /**
     * The address of a role for messages: host:port, or the seeds, with tls:// when TLS is on.
     *
     * @param array $settings
     * @param string $role
     * @return string
     */
    public static function address( array $settings, $role = 'write' )
    {
        $scheme = $settings['tls'] ? 'tls://' : '';
        if ( $settings['mode'] === 'cluster' )
            return 'cluster ' . $scheme . implode( ',', $settings['seeds'] );
        if ( $role === 'read' && $settings['read_host'] !== '' )
            return $scheme . $settings['read_host'] . ':' . $settings['read_port'];
        return $scheme . $settings['host'] . ':' . $settings['port'];
    }

    /**
     * A new connection for a role, connected, authenticated and on its database.
     *
     * @param string $role write or read
     * @return Redis|RedisCluster|object|null null when the role is down for this request
     */
    public static function open( $role = 'write' )
    {
        if ( !empty( self::$down[$role] ) )
            return null;
        $settings = self::settings();
        if ( $settings['deprecated'] && !self::$noticed && class_exists( 'eZDebug' ) && method_exists( 'eZDebug', 'writeNotice' ) )
        {
            self::$noticed = true;
            eZDebug::writeNotice( 'Deprecated Valkey connection settings in use (' . implode( ', ', $settings['deprecated'] )
                                  . '); move them to valkey.ini [ValkeySettings] Host, Port, Database ...', __METHOD__ );
        }
        try
        {
            return self::$opener !== null ? call_user_func( self::$opener, $settings, $role ) : self::connect( $settings, $role );
        }
        catch ( Throwable $e )
        {
            self::$down[$role] = true;
            $message = 'Cannot connect to Valkey at ' . self::address( $settings, $role ) . ': ' . self::maskedMessage( $e->getMessage(), $settings );
            if ( class_exists( 'eZDebug' ) )
                eZDebug::writeError( $message, __METHOD__ );
            return null;
        }
    }

    /**
     * A new connection for settings of parse() that did not come from eZINI, for a consumer that cannot read settings
     * while settings are being loaded (sevenx_valkey_cache's INI cache, from EXP_INI__valkey__ValkeySettings__...
     * environment variables). Failures are logged without the password; no role is marked down.
     *
     * @param array $settings of parse()
     * @param string $role write or read
     * @return Redis|RedisCluster|object|null
     */
    public static function openWith( array $settings, $role = 'write' )
    {
        try
        {
            return self::$opener !== null ? call_user_func( self::$opener, $settings, $role ) : self::connect( $settings, $role );
        }
        catch ( Throwable $e )
        {
            if ( class_exists( 'eZDebug' ) )
                eZDebug::writeError( 'Cannot connect to Valkey at ' . self::address( $settings, $role ) . ': ' . self::maskedMessage( $e->getMessage(), $settings ), __METHOD__ );
            return null;
        }
    }

    /**
     * The connection of a role shared by the request (for consumers that set no options of their own).
     *
     * @param string $role
     * @return Redis|RedisCluster|object|null
     */
    public static function shared( $role = 'write' )
    {
        if ( !array_key_exists( $role, self::$shared ) || self::$shared[$role] === null )
            self::$shared[$role] = self::open( $role );
        return self::$shared[$role];
    }

    /** Gives up on a role (or all) for the rest of the request, e.g. after a command lost the connection */
    public static function markDown( $role = null )
    {
        foreach ( $role === null ? array( 'write', 'read' ) : array( $role ) as $r )
        {
            self::$down[$r] = true;
            unset( self::$shared[$r] );
        }
    }

    /** @return bool whether a role is marked down */
    public static function isDown( $role = 'write' )
    {
        return !empty( self::$down[$role] );
    }

    /**
     * Opens a connection with php-redis.
     *
     * @throws RedisException|RuntimeException
     */
    protected static function connect( array $settings, $role )
    {
        if ( !class_exists( 'Redis' ) )
            throw new RuntimeException( 'the PHP extension redis is not loaded' );
        $password = self::password( $settings );
        $auth = null;
        if ( $password !== null )
            $auth = $settings['username'] !== '' ? array( $settings['username'], $password ) : $password;
        $context = null;
        if ( $settings['tls'] )
        {
            $context = array( 'verify_peer' => true, 'verify_peer_name' => true );
            if ( $settings['tls_ca_file'] !== '' )
                $context['cafile'] = $settings['tls_ca_file'];
        }

        if ( $settings['mode'] === 'cluster' )
        {
            if ( !class_exists( 'RedisCluster' ) )
                throw new RuntimeException( 'the redis extension has no RedisCluster' );
            $seeds = array();
            foreach ( $settings['seeds'] as $seed )
                $seeds[] = ( $settings['tls'] ? 'tls://' : '' ) . $seed;
            $arguments = array( null, $seeds, $settings['connect_timeout'], $settings['read_timeout'], $settings['persistent'], $auth );
            if ( $context !== null )
                $arguments[] = $context;
            $class = new ReflectionClass( 'RedisCluster' );
            $redis = $class->newInstanceArgs( $arguments );
            if ( $role === 'read' && defined( 'RedisCluster::OPT_SLAVE_FAILOVER' ) )
                $redis->setOption( RedisCluster::OPT_SLAVE_FAILOVER, RedisCluster::FAILOVER_DISTRIBUTE_SLAVES );
            if ( $settings['database'] !== 0 && class_exists( 'eZDebug' ) && method_exists( 'eZDebug', 'writeNotice' ) )
                eZDebug::writeNotice( 'valkey.ini [ValkeySettings] Database is ignored in cluster mode (only database 0 exists)', __METHOD__ );
            return $redis;
        }

        $host = $settings['host'];
        $port = $settings['port'];
        if ( $role === 'read' && $settings['read_host'] !== '' )
        {
            $host = $settings['read_host'];
            $port = $settings['read_port'];
        }
        $redis = new Redis();
        $target = ( $settings['tls'] ? 'tls://' : '' ) . $host;
        $arguments = array( $target, $port, $settings['connect_timeout'], null, 0, $settings['read_timeout'] );
        if ( $context !== null )
            $arguments[] = array( 'stream' => $context );
        if ( $settings['persistent'] )
        {
            $arguments[3] = 'exp-' . $role;
            $redis->pconnect( ...$arguments );
        }
        else
        {
            $redis->connect( ...$arguments );
        }
        if ( $auth !== null )
            $redis->auth( $auth );
        if ( $settings['database'] !== 0 )
            $redis->select( $settings['database'] );
        return $redis;
    }

    /** @return string $message without the password */
    public static function maskedMessage( $message, array $settings )
    {
        $password = self::password( $settings );
        if ( $password !== null && $password !== '' )
            $message = str_replace( $password, '********', $message );
        return $message;
    }
}
