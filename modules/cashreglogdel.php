<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
[$regid, $userid] = array_values($DB->GetRow('SELECT regid, userid FROM cashreglog WHERE id = ?', array($id)) ?: array(null, null));

if (!$regid) {
    $SESSION->redirect('?m=cashreglist');
}

if ($DB->GetOne(
    'SELECT rights FROM cashrights WHERE userid=? AND regid=?',
    array(
        Auth::GetCurrentUser(),
        $regid
    )
) < 256) {
    $SMARTY->display('noaccess.html');
    $SESSION->close();
    die;
}

if ($SYSLOG) {
    $args = array(
        SYSLOG::RES_CASHREGHIST => $id,
        SYSLOG::RES_CASHREG => $regid,
        SYSLOG::RES_USER => $userid,
    );
    $SYSLOG->AddMessage(SYSLOG::RES_CASHREGHIST, SYSLOG::OPER_DELETE, $args);
}
$DB->Execute('DELETE FROM cashreglog WHERE id = ?', array($id));

$SESSION->redirect_to_history_entry();
