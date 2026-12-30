<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = empty($_GET['id']) ? null : intval($_GET['id']);

if ($id) {
    if (!$DB->GetOne('SELECT 1 FROM zipcodes WHERE stateid=? LIMIT 1', array($id))) {
        $DB->Execute('DELETE FROM states WHERE id=?', array($id));
        if ($SYSLOG) {
            $args = array(SYSLOG::RES_STATE => $id);
            $SYSLOG->AddMessage(SYSLOG::RES_STATE, SYSLOG::OPER_DELETE, $args);
        }
    }
}

$SESSION->redirect_to_history_entry();
