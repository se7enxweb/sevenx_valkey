<?php
/**
 * File containing the BootstrapSmokeTest class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package sevenx_valkey
 */

use PHPUnit\Framework\TestCase;

class BootstrapSmokeTest extends TestCase
{
    public function testBootstrapLoadsFakeAndClasses()
    {
        $this->assertTrue( method_exists( 'Redis', 'resetFake' ), 'The fake Redis is loaded.' );
        $this->assertTrue( class_exists( 'sevenxTemplateValkeyOperator' ) );
        $this->assertTrue( class_exists( 'sevenxValkey' ) );
    }
}
