<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace LMS\Tests;

/**
 * LMSPaginationLongTest
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class LMSPaginationLongTest extends \PHPUnit_Framework_TestCase
{
    
    public function testDisplayGoToAlwaysReturnsFalse()
    {
        $pagination = new \LMSPaginationLong(1, 1, 1);
        $this->assertEquals($pagination->displayGoTo(), false);
        $pagination->setTotal(100);
        $this->assertEquals($pagination->displayGoTo(), false);
    }
    
    public function testDisplayLinkAlwaysReturnsTrue()
    {
        $pagination = new \LMSPaginationLong(1, 100, 1);
        for ($i = 1; $i <= 100; $i++) {
            $this->assertEquals($pagination->displayGoTo($i), false);
        }
    }
}
