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
  \class sevenxTemplateValkeyOperator eztemplateimageoperator.php
  \ingroup eZTemplateOperators
  \brief Valkey Database Commands and Parameters Supported using operator "valkey"

  This operator allows a connection to a valkey compatible database to run arbatrary commands
*/

class sevenxTemplateValkeyOperator
{
    /**
     * Initializes the valkey operator with the operator name $name.
     *
     * @param string $valkeyName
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
            // Checked before connecting: a refused command must not open a connection.
            if ( self::commandKeyMode( $namedParameters['function'] ) === null )
            {
                $name = is_string( $namedParameters['function'] ) ? $namedParameters['function'] : gettype( $namedParameters['function'] );
                eZDebug::writeError( "$operatorName: command '$name' is not allowed; add it to [ValkeySettings] AllowedCommands in valkey.ini." );
                return;
            }

            $valkeyDB = sevenxValkey::connection();
            if ( $valkeyDB === null )
                return;

            $command = $namedParameters['function'];
            $commandParameters = $namedParameters['function_parameters'];
            $commandOutput = $namedParameters['function_output'];

            // Positional string arguments only: a hash must not become named arguments.
            if ( $commandParameters === false || $commandParameters === null )
                $commandParameters = array();
            elseif ( !is_array( $commandParameters ) )
                $commandParameters = array( $commandParameters );
            $commandParameters = array_map( 'strval', array_values( $commandParameters ) );
            $commandParameters = array_merge( array( $command ), $commandParameters );

            $result = call_user_func_array(array($valkeyDB, "rawCommand"), $commandParameters );

            if( $commandOutput )
            {
                $inputValue = $result;
            }
        }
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

        $allowed = eZINI::instance( 'valkey.ini' )->variable( 'ValkeySettings', 'AllowedCommands' );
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