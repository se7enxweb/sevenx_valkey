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
  \class sevenxValkey eztemplateimageoperator.php
  \ingroup eZTemplateOperators
  \brief Valkey Database Commands and Parameters Supported using operator "valkey"

  This operator allows a connection to a valkey compatible database to run arbatrary commands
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
     * @param array $configuration php-redis 6 connection options
     */
    public function __construct( $configuration = array() )
    {
        parent::__construct( $configuration );
    }
}

?>