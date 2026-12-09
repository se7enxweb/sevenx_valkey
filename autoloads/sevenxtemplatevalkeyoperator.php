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
            $iniValkey = eZINI::instance( 'valkey.ini' );
            $configuration = (array) $iniValkey->variable( "ValkeySettings", "DatabaseConnectionConfiguration" );

            $valkeyDB = new sevenxValkey( $configuration );

            $command = $namedParameters['function'];
            $commandParameters = $namedParameters['function_parameters'];
            $commandOutput = $namedParameters['function_output'];
            $commandParameters = array_merge( array( $command ), $commandParameters );

            $result = call_user_func_array(array($valkeyDB, "rawCommand"), $commandParameters );

            if( $commandOutput )
            {
                $inputValue = $result;
            }

            $valkeyDB->close();
        }
    }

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