<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSPaginationLong
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class LMSPaginationLong extends LMSPagination
{
    
    /**
     * Determines if "go to" should be displayed
     *
     * @return boolean True if "go to" should be displated, false otherwise
     */
    public function displayGoTo()
    {
        return false;
    }
    
    /**
     * Determines if link to given page should be displayed
     *
     * @return boolean True if link should be displated, false otherwise
     */
    public function displayLink($link_page)
    {
        return true;
    }
}
