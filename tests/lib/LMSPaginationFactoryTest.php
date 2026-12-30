<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace LMS\Tests;

/**
 * LMSPaginationFactoryTest
 *
 */
class LMSPaginationFactoryTest extends \PHPUnit_Framework_TestCase
{
    
    public function testIfShortFactoryFlagWorks()
    {
        $pagination = \LMSPaginationFactory::getPagination(1, 1, 1, true, null);
        $this->assertInstanceOf('LMSPaginationShort', $pagination);
    }
    
    public function testIfLongFactoryFlagWorks()
    {
        $pagination = \LMSPaginationFactory::getPagination(1, 1, 1, false, null);
        $this->assertInstanceOf('LMSPaginationLong', $pagination);
    }
}
