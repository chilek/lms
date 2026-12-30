<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSPaginationShort
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class LMSPaginationShort extends LMSPagination
{
    
    /**
     * Determines if "go to" should be displayed
     *
     * @return boolean True if "go to" should be displated, false otherwise
     */
    public function displayGoTo()
    {
        if ($this->getPages() > 9) {
            return true;
        } else {
            return false;
        }
    }
    
    /**
     * Determines if link to given page should be displayed
     *
     * @return boolean True if link should be displated, false otherwise
     */
    public function displayLink($link_page)
    {
        if ($link_page < 3) {
            return true;
        } elseif ($link_page > $this->getPages() - 2) {
            return true;
        } elseif ($link_page > $this->getPage() - 3 && $link_page < $this->getPage() + 3) {
            return true;
        } else {
            return false;
        }
    }
}
