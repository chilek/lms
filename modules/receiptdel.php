<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    $regid = $DB->GetOne('SELECT DISTINCT regid FROM receiptcontents WHERE docid=?', array($id));
    if ($DB->GetOne('SELECT rights FROM cashrights WHERE userid=? AND regid=?', array(Auth::GetCurrentUser(), $regid)) < 256) {
        $SMARTY->display('noaccess.html');
        $SESSION->close();
        die;
    }

    $DB->BeginTrans();
    $LMS->ReceiptDelete($id);
    $DB->CommitTrans();
}

$SESSION->redirect('?m=receiptlist');
