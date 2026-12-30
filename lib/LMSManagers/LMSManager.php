<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSManager
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
abstract class LMSManager
{
    protected $db;
    protected $auth;
    protected $cache;
    protected $syslog;

    public function __construct(?LMSDBInterface $db = null, ?Auth $auth = null, ?LMSCache $cache = null, ?SYSLOG $syslog = null)
    {
        $this->db = $db;
        $this->auth = $auth;
        $this->cache = $cache;
        $this->syslog = $syslog;
    }
}
