<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $LMS->UpdateRegisterData($_POST['name'], $_POST['url'], $_POST['hidden'] == 1);
    $SESSION->redirect('?m=welcome');
}

$layout['pagetitle'] = trans('Register your installation today! ;-)');

$SMARTY->assign('uiid', $LMS->GetUniqueInstallationID());
$SMARTY->assign('regdata', $LMS->GetRegisterData());
$SMARTY->display('register.html');
