<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if ($SYSLOG) {
        $config = $DB->GetRow('SELECT instanceid, hostid FROM daemonconfig c
			JOIN daemoninstances i ON i.id = c.instanceid WHERE c.id = ?', array($id));
        $args = array(
            SYSLOG::RES_DAEMONINST => $config['instanceid'],
            SYSLOG::RES_HOST => $config['hostid'],
            SYSLOG::RES_DAEMONCONF => $id
        );
        $SYSLOG->AddMessage(SYSLOG::RES_DAEMONCONF, SYSLOG::OPER_DELETE, $args);
    }
    $DB->Execute('DELETE FROM daemonconfig WHERE id = ?', array($id));
}

$SESSION->get_history_entry();
