<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if (($DB->GetOne('SELECT 1 FROM cash WHERE taxid=? LIMIT 1', array($id))
        + $DB->GetOne('SELECT 1 FROM tariffs WHERE taxid=? LIMIT 1', array($id))
        + $DB->GetOne('SELECT 1 FROM invoicecontents WHERE taxid=? LIMIT 1', array($id))
        + $DB->GetOne('SELECT 1 FROM liabilities WHERE taxid=? LIMIT 1', array($id))
        ) == 0) {
        $DB->Execute('DELETE FROM taxes WHERE id=?', array($id));
        if ($SYSLOG) {
            $args = array(SYSLOG::RES_TAX => $id);
            $SYSLOG->AddMessage(SYSLOG::RES_TAX, SYSLOG::OPER_DELETE, $args);
        }
    }
}

$SESSION->redirect_to_history_entry();
