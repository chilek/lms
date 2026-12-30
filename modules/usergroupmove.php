<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$from = intval($_GET['from']);
$to = intval($_GET['to']);

if ($LMS->UsergroupExists($from) && $LMS->UsergroupExists($to)) {
    if ($ids = $DB->GetCol('SELECT id, usergroupid FROM userassignments WHERE usergroupid = ' . $from)) {
        foreach ($ids as $id) {
            $DB->Execute('UPDATE userassignments SET usergroupid=?
					WHERE usergroupid=?', array($to, $from));
            if ($SYSLOG) {
                $args = array(
                    SYSLOG::RES_USERASSIGN => $id,
                    SYSLOG::RES_USERGROUP => $to
                );
                $SYSLOG->AddMessage(SYSLOG::RES_ASSIGN, SYSLOG::OPER_UPDATE, $args);
            }
        }
    }

    $SESSION->redirect('?m=usergroupinfo&id=' . $to);
} else {
    $SESSION->redirect_to_history_entry();
}
