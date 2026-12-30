<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = $_GET['id'];

if ($id) {
    if (!$DB->GetOne('SELECT 1 FROM cash WHERE sourceid = ?', array($id))
        && !$DB->GetOne('SELECT 1 FROM cashimport WHERE sourceid = ?', array($id))) {
        $DB->Execute('DELETE FROM cashsources WHERE id = ?', array($id));
        if ($SYSLOG) {
            $args = array(SYSLOG::RES_CASHSOURCE => $id);
            $SYSLOG->AddMessage(SYSLOG::RES_CASHSOURCE, SYSLOG::OPER_DELETE, $args);
        }
    }
}

$SESSION->redirect_to_history_entry('m=cashsourcelist');
