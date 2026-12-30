<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class UserpanelDocumentHandler
{
    private $db;
    private $smarty;
    private $customerid;
    private static $instance = null;

    public function __construct($db, $smarty, $customerid)
    {
        $this->db = $db;
        $this->smarty = $smarty;
        $this->customerid = $customerid;
        self::$instance = $this;
    }

    public static function getInstance()
    {
        return self::$instance;
    }

    public function getDocumentWarnings()
    {
        return $this->db->GetOne(
            'SELECT COUNT(*)
            FROM documents
            WHERE type < 0 AND customerid = ? AND closed = 0 AND (confirmdate = -1 OR confirmdate >= ?NOW?)',
            array($this->customerid)
        );
    }
}
