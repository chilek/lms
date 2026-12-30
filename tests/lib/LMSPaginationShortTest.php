<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace LMS\Tests;

/**
 * LMSPaginationShortTest
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class LMSPaginationShortTest extends \PHPUnit_Framework_TestCase
{
    
    public function testDisplayGoToReturnsFalseIfNumberOfPagesIsLessThanOrEqualNine()
    {
        $pagination = new \LMSPaginationShort(1, 1, 1);
        $this->assertEquals($pagination->displayGoTo(), false);
        for ($i = 2; $i <= 9; $i++) {
            $pagination->setTotal($i);
            $this->assertEquals(false, $pagination->displayGoTo(), "Fails when i == $i");
        }
    }
    
    public function testDisplayGoToReturnsFalseIfNumberOfPagesIsGreaterThanNine()
    {
        $pagination = new \LMSPaginationShort(1, 1, 1);
        for ($i = 10; $i < 99; $i++) {
            $pagination->setTotal($i++);
            $this->assertEquals(true, $pagination->displayGoTo(), "Fails when i == $i");
        }
    }
    
    public function testDisplayLinkReturnsTrueIfLinkPageIsInRangeOf2FromCurrentPage()
    {
        $pagination = new \LMSPaginationShort(10, 100, 1);
        for ($i = 8; $i <= 12; $i++) {
            $this->assertEquals(true, $pagination->displayLink($i), "Fails when i == $i");
        }
    }
    
    public function testDisplayLinkReturnsTrueIfLinkPageIsInRangeOf1FromFirstPage()
    {
        $pagination = new \LMSPaginationShort(10, 100, 1);
        for ($i = 1; $i <= 2; $i++) {
            $this->assertEquals(true, $pagination->displayLink($i), "Fails when i == $i");
        }
    }
    
    public function testDisplayLinkReturnsTrueIfLinkPageIsInRangeOf1FromLastPage()
    {
        $pagination = new \LMSPaginationShort(10, 100, 1);
        for ($i = $pagination->getPages() - 1; $i <= $pagination->getPages(); $i++) {
            $this->assertEquals(true, $pagination->displayLink($i), "Fails when i == $i");
        }
    }
    
    public function testDisplayLinkReturnsFalseIfLinkPageIsNotInRangeOf3FromFirstOrLastOrCurrentPage()
    {
        $pagination = new \LMSPaginationShort(10, 100, 1);
        for ($i = 3; $i < 8; $i++) {
            $this->assertEquals(false, $pagination->displayLink($i), "Fails when i == $i");
        }
        for ($i = 13; $i < 99; $i++) {
            $this->assertEquals(false, $pagination->displayLink($i), "Fails when i == $i");
        }
    }
}
