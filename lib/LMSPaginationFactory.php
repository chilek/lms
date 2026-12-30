<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSPaginationFactory
 *
 */
class LMSPaginationFactory
{
    
    /**
     * Returns pagination
     *
     * @param int $page Page
     * @param int $total Total
     * @param int $per_page Per page
     * @param boolean $short Short
     * @param string $instance_name Instance name
     * @return \LMSPagination Pagination
     */
    public static function getPagination($page, $total, $per_page, $short = false, $instance_name = null)
    {
        $pagination = null;
        if ($short) {
            $pagination = new LMSPaginationShort($page, $total, $per_page, $instance_name);
        } else {
            $pagination = new LMSPaginationLong($page, $total, $per_page, $instance_name);
        }
        return $pagination;
    }
}
