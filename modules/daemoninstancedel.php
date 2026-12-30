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
        $hostid = $DB->GetOne('SELECT hostid FROM daemoninstances WHERE id = ?', array($id));
        $args = array(
            SYSLOG::RES_HOST => $hostid,
            SYSLOG::RES_DAEMONINST => $id
        );
        $SYSLOG->AddMessage(SYSLOG::RES_DAEMONINST, SYSLOG::OPER_DELETE, $args);
        $configs = $DB->GetCol('SELECT id FROM daemonconfig WHERE instanceid = ?', array($id));
        if (!empty($configs)) {
            foreach ($configs as $config) {
                $args[SYSLOG::RES_DAEMONCONF] = $config;
                $SYSLOG->AddMessage(SYSLOG::RES_DAEMONCONF, SYSLOG::OPER_DELETE, $args);
            }
        }
    }
    $DB->Execute('DELETE FROM daemoninstances WHERE id = ?', array($id));
    $DB->Execute('DELETE FROM daemonconfig WHERE instanceid = ?', array($id));
}

$SESSION->redirect_to_history_entry();
