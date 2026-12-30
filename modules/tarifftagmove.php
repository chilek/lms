<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$from = intval($_GET['from']);
$to = intval($_GET['to']);

if ($LMS->TarifftagExists($from) && $LMS->TarifftagExists($to) && $_GET['is_sure'] == 1) {
    if ($ids = $DB->GetCol('SELECT id, tariffid FROM tariffassignments WHERE tarifftagid = ' . $from)) {
        foreach ($ids as $id) {
            $DB->Execute('UPDATE tariffassignments SET tarifftagid=?
					WHERE tarifftagid=?', array($to, $from));
            if ($SYSLOG) {
                $args = array(
                    SYSLOG::RES_TARIFFASSIGN => $id,
                    SYSLOG::RES_TARIFFTAG => $to
                );
                $SYSLOG->AddMessage(SYSLOG::RES_ASSIGN, SYSLOG::OPER_UPDATE, $args);
            }
        }
    }

    $SESSION->redirect('?m=tarifftaginfo&id=' . $to);
} else {
    $SESSION->redirect_to_history_entry();
}
