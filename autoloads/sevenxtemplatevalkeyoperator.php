<?php
/**
 * File containing the sevenxTemplateValkeyOperator class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

/*!
  \class sevenxTemplateValkeyOperator sevenxtemplatevalkeyoperator.php
  \ingroup eZTemplateOperators
  \brief Valkey Database Commands and Parameters Supported using operator "valkey"

  This operator allows a connection to a valkey compatible database to run the commands allowed in valkey.ini
*/

class sevenxTemplateValkeyOperator
{
    /**
     * Initializes the valkey operator with the operator name $name.
     *
     * @param string $valkeyName Name under which the operator is registered.
     */
    public function __construct( $valkeyName = "valkey" )
    {
        $this->Operators = array( $valkeyName );
    }

    function operatorTemplateHints()
    {
        return array( 'valkey' => array( 'input' => true,
                                         'output' => true,
                                         'output-type' => array( 'objectproxy', 'keep' ),
                                         'parameters' => true ) );
    }

    /*!
     Run a given valkey command and return the results of the command.
    */
    function modify( $tpl, $operatorName, $operatorParameters, $rootNamespace, $currentNamespace, &$inputValue, $namedParameters,
                     $placement )
    {
        if ( !class_exists( 'Redis' ) || !sevenxValkey::isSupported() )
        {
            eZDebug::writeError( "$operatorName cannot be used: it requires the php-redis extension, version 6.0 or newer." );
            return;
        }

        if ( $operatorName == 'valkey' )
        {
            $command = $namedParameters['function'];
            // Only the command name is logged, never the arguments (they may hold
            // data), and only as printable ASCII cut to 40 characters, so that a
            // template cannot write line breaks or markup into the debug log.
            $name = self::logName( $command );

            // Checked before connecting: a refused command must not open a connection.
            $keyMode = self::commandKeyMode( $command );
            if ( $keyMode === null )
            {
                eZDebug::writeError( "$operatorName: command '$name' is not allowed; add it to [ValkeySettings] AllowedCommands in valkey.ini.", __METHOD__ );
                return;
            }

            $commandOutput = $namedParameters['function_output'];

            // Checked before connecting, like the command name.
            $commandParameters = self::normaliseParameters( $namedParameters['function_parameters'] );
            if ( $commandParameters === null )
            {
                eZDebug::writeError( "$operatorName: command '$name' was not sent: its parameters must be strings or numbers, not arrays or objects.", __METHOD__ );
                if ( $commandOutput )
                    $inputValue = false;
                return;
            }

            $valkeyDB = sevenxValkey::connection();
            if ( $valkeyDB === null )
            {
                // Same value as a command that fails on a broken connection.
                if ( $commandOutput )
                    $inputValue = null;
                return;
            }

            $commandParameters = self::prefixKeys( $commandParameters, $keyMode, self::keyPrefix() );
            $commandParameters = array_merge( array( $command ), $commandParameters );

            try
            {
                // php-redis keeps the last error reply until it is cleared.
                $valkeyDB->clearLastError();
                $result = call_user_func_array( array( $valkeyDB, 'rawCommand' ), $commandParameters );
                // An error reply comes back as false, as does a missing key; only
                // the last error tells them apart.
                $errorReply = $result === false ? $valkeyDB->getLastError() : null;
            }
            catch ( \Throwable $e )
            {
                eZDebug::writeError( "$operatorName: command '$name' failed: " . get_class( $e ), __METHOD__ );
                try
                {
                    $stillConnected = $valkeyDB->isConnected();
                }
                catch ( \Throwable $ignored )
                {
                    $stillConnected = false;
                }
                if ( !$stillConnected )
                    sevenxValkey::markDown();
                if ( $commandOutput )
                    $inputValue = null;
                return;
            }

            if ( is_string( $errorReply ) && $errorReply !== '' )
            {
                // Only the error code (ERR, WRONGTYPE, ...): the message may quote arguments.
                $code = preg_match( '/^[A-Z][A-Z_]{0,30}/', $errorReply, $match ) ? $match[0] : 'an error';
                eZDebug::writeError( "$operatorName: command '$name' failed: the server answered $code", __METHOD__ );
                $valkeyDB->clearLastError();
            }

            if ( $commandOutput )
            {
                $inputValue = $result;
            }
        }
    }

    /**
     * Returns a command name that is safe to write to the debug log.
     *
     * Every byte outside printable ASCII (spaces, line breaks, control and
     * multibyte characters) becomes "?", HTML special characters become "?"
     * as well, and the result is cut to 40 characters. A value that is not a
     * string is named by its type.
     *
     * @param mixed $command Command name as given by the template.
     * @return string
     */
    public static function logName( $command )
    {
        if ( !is_string( $command ) )
            return gettype( $command );
        return substr( preg_replace( '/[^\x21-\x7e]|[<>&"\']/', '?', $command ), 0, 40 );
    }

    /**
     * Turns the parameters given by the template into positional strings.
     *
     * false or null mean no parameters, a single value is one parameter, and
     * the values of an array are taken in order with their keys ignored, so a
     * hash never becomes named arguments. Arrays and objects (also those with
     * __toString()) are not accepted as values.
     *
     * @param mixed $parameters Parameters as given by the template.
     * @return string[]|null The parameters as strings; null if one is not a scalar.
     */
    public static function normaliseParameters( $parameters )
    {
        if ( $parameters === false || $parameters === null )
            return array();
        if ( !is_array( $parameters ) )
            $parameters = array( $parameters );

        $strings = array();
        foreach ( $parameters as $parameter )
        {
            if ( $parameter !== null && !is_scalar( $parameter ) )
                return null;
            $strings[] = (string)$parameter;
        }
        return $strings;
    }

    /**
     * Returns the key position mode of an allowed command.
     *
     * Reads [ValkeySettings] AllowedCommands in valkey.ini. Names are compared
     * lower-case. A command that is not listed, or listed with a mode other
     * than first, all, pairs or none, counts as not allowed.
     *
     * @param mixed $command Command name as given by the template.
     * @return string|null 'first', 'all', 'pairs' or 'none'; null if not allowed.
     */
    public static function commandKeyMode( $command )
    {
        if ( !is_string( $command ) || $command === '' )
            return null;

        // hasVariable() first: the kernel logs every read of a missing setting.
        $ini = eZINI::instance( 'valkey.ini' );
        if ( !$ini->hasVariable( 'ValkeySettings', 'AllowedCommands' ) )
            return null;
        $allowed = $ini->variable( 'ValkeySettings', 'AllowedCommands' );
        if ( !is_array( $allowed ) )
            return null;

        $name = strtolower( $command );
        $mode = null;
        foreach ( $allowed as $listedName => $listedMode )
        {
            // Entries without a name (the "AllowedCommands[]" line) are ignored.
            if ( !is_string( $listedName ) || strtolower( $listedName ) !== $name )
                continue;
            $mode = is_string( $listedMode ) ? strtolower( trim( $listedMode ) ) : null;
        }

        return in_array( $mode, self::KEY_MODES, true ) ? $mode : null;
    }

    /**
     * Returns [ValkeySettings] KeyPrefix from valkey.ini.
     *
     * @return string The prefix; '' if unset or not a scalar value. A missing setting is not logged.
     */
    public static function keyPrefix()
    {
        $ini = eZINI::instance( 'valkey.ini' );
        if ( !$ini->hasVariable( 'ValkeySettings', 'KeyPrefix' ) )
            return '';
        $prefix = $ini->variable( 'ValkeySettings', 'KeyPrefix' );
        // false is what a missing setting reads as; arrays have no string form.
        if ( !is_scalar( $prefix ) || is_bool( $prefix ) )
            return '';
        return (string)$prefix;
    }

    /**
     * Prepends the prefix to the key arguments of a command.
     *
     * php-redis applies its own prefix option only to typed methods, not to
     * rawCommand(), so the operator prefixes keys itself by their position.
     *
     * @param string[] $arguments Command arguments without the command name.
     * @param string $keyMode 'first', 'all', 'pairs' or 'none'.
     * @param string $prefix Prefix to prepend; '' leaves the arguments unchanged.
     * @return string[]
     */
    public static function prefixKeys( array $arguments, $keyMode, $prefix )
    {
        if ( $prefix === '' )
            return $arguments;

        foreach ( $arguments as $index => $argument )
        {
            if ( ( $keyMode === 'first' && $index === 0 )
                 || $keyMode === 'all'
                 || ( $keyMode === 'pairs' && $index % 2 === 0 ) )
            {
                $arguments[$index] = $prefix . $argument;
            }
        }
        return $arguments;
    }

    /// Valid values of AllowedCommands entries.
    const KEY_MODES = array( 'first', 'all', 'pairs', 'none' );

    /*!
     Returns the operators in this class.
    */
    function operatorList()
    {
        return $this->Operators;
    }

    /*!
     \return true to tell the template engine that the parameter list exists per operator type.
    */
    function namedParameterPerOperator()
    {
        return true;
    }

    /*!
     See eZTemplateOperator::namedParameterList
    */
    function namedParameterList()
    {
        return array( 'valkey' => array( "function" => array( 'type' => 'string',
                                                                'required' => true,
                                                                'default' => false ),
                                              "function_parameters" => array( "type" => "mixed",
                                                                 "required" => false,
                                                                 "default" => false ),
                                              "function_output" => array( "type" => "boolean",
                                                                 "required" => false,
                                                                 "default" => true )
                                              )
                );
    }

    /// \privatesection
    /// The operator array
    public $Operators;
}

?>