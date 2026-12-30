<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['action'])) {
    if (!AccessRights::getInstance()->checkRights('cashsourceedit', (array) $LMS->GetUserRights(Auth::GetCurrentUser()))) {
        access_denied();
    }
    if ($_GET['action'] == 'enable') {
        $DB->Execute("Update cashsources set deleted = 0 where id = ? ", array($_GET['id']));
    } elseif ($_GET['action'] == 'disable') {
        $DB->Execute("Update cashsources set deleted = 1 where id = ?", array($_GET['id']));
    }
    $SESSION->redirect('?m=cashsourcelist');
}


$layout['pagetitle'] = trans('Cash Import Source List');

$SESSION->add_history_entry();

$SMARTY->assign('sourcelist', $LMS->getCashSources());
$SMARTY->display('cash/cashsourcelist.html');
