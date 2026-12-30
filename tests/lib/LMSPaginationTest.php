<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace LMS\Tests;

/**
 * LMSPaginationTest
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class LMSPaginationTest extends \PHPUnit_Framework_TestCase
{

    public function testConstructorThrowsDomainExceptionIfPageIsNotAnInteger()
    {
        $this->setExpectedException('DomainException', 'Page must be integer!');
        $page = 'not an integer';
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfPageIsZero()
    {
        $this->setExpectedException('DomainException', 'Page must be greater than 0!');
        $page = 0;
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfPageIsNegative()
    {
        $this->setExpectedException('DomainException', 'Page must be greater than 0!');
        $page = -1;
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfTotalIsNotAnInteger()
    {
        $this->setExpectedException('DomainException', 'Total must be integer!');
        $page = 1;
        $total = 'not an integer';
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfTotalNegative()
    {
        $this->setExpectedException('DomainException', 'Total must be greater than or equal to 0!');
        $page = 1;
        $total = -1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfPerPageIsNotAnInteger()
    {
        $this->setExpectedException('DomainException', 'Per page must be integer!');
        $page = 1;
        $total = 1;
        $per_page = 'not an integer';
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfPerPageIsZero()
    {
        $this->setExpectedException('DomainException', 'Per page must be greater than 0!');
        $page = 1;
        $total = 1;
        $per_page = 0;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testConstructorThrowsDomainExceptionIfPerPageIsNegative()
    {
        $this->setExpectedException('DomainException', 'Per page must be greater than 0!');
        $page = 1;
        $total = 1;
        $per_page = -1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
    }

    public function testGetPageReturnsValueThatHasBeenSet()
    {
        $page = 1;
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
        $this->assertEquals($page, $pagination->getPage());
        $new_page = 2;
        $pagination->setPage($new_page);
        $this->assertEquals($new_page, $pagination->getPage());
    }

    public function testGetTotalReturnsValueThatHasBeenSet()
    {
        $page = 1;
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
        $this->assertEquals($total, $pagination->getTotal());
        $new_total = 2;
        $pagination->setTotal($new_total);
        $this->assertEquals($new_total, $pagination->getTotal());
    }

    public function testGetPerPageReturnsValueThatHasBeenSet()
    {
        $page = 1;
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
        $this->assertEquals($per_page, $pagination->getPerPage());
        $new_per_page = 2;
        $pagination->setPerPage($new_per_page);
        $this->assertEquals($new_per_page, $pagination->getPerPage());
    }
    
    public function testGetPagesReturnsDivisionOfTotalAndPerPageRoundedUp()
    {
        $page = 1;
        $total = 1;
        $per_page = 1;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
        $this->assertEquals(1, $pagination->getPages());
        $pagination->setTotal(0);
        $this->assertEquals(0, $pagination->getPages());
        $pagination->setPerPage(10);
        $this->assertEquals(0, $pagination->getPages());
        $pagination->setTotal(35);
        $this->assertEquals(4, $pagination->getPages());
    }
    
    public function testFirstOnPage()
    {
        $page = 1;
        $total = 111;
        $per_page = 10;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
        $this->assertEquals(1, $pagination->getFirstOnPage());
        $pagination->setPage(3);
        $this->assertEquals(21, $pagination->getFirstOnPage());
        $pagination->setPage(12);
        $this->assertEquals(111, $pagination->getFirstOnPage());
    }
    
    public function testLastOnPage()
    {
        $page = 1;
        $total = 111;
        $per_page = 10;
        $pagination = \LMSPaginationFactory::getPagination($page, $total, $per_page);
        $this->assertEquals(10, $pagination->getLastOnPage());
        $pagination->setPage(3);
        $this->assertEquals(30, $pagination->getLastOnPage());
        $pagination->setPage(12);
        $this->assertEquals(111, $pagination->getLastOnPage());
    }
}
