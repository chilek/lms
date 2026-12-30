<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$reglog = $DB->GetRow(
    'SELECT l.*, vusers.name AS username
			FROM cashreglog l
			LEFT JOIN vusers ON (l.userid = vusers.id)
			WHERE l.id = ?',
    array(intval($_GET['id']))
);

if (!$reglog) {
        $SESSION->redirect('?m=cashreglist');
}

if (!$DB->GetOne('SELECT rights FROM cashrights WHERE userid=? AND regid=?', array(Auth::GetCurrentUser(), $reglog['regid']))) {
        $SMARTY->display('noaccess.html');
        $SESSION->close();
        die;
}

$reglog['time'] = date('Y/m/d H:i', $reglog['time']);

$layout['pagetitle'] = trans('Cash History Entry Info');

$SMARTY->assign('reglog', $reglog);
$SMARTY->display('cash/cashregloginfo.html');
