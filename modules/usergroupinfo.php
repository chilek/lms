<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = !empty($_GET['id']) ? $_GET['id'] : null;

if (!$id || !$LMS->UsergroupExists($id)) {
    $SESSION->redirect('?m=usergrouplist');
}

$usergroup = $LMS->UsergroupGet($id);
$users = $LMS->GetUserWithoutGroupNames($id);
$userscount = empty($users) ? 0 : count($users);

$layout['pagetitle'] = trans('Group Info: $a', $usergroup['name']);

$SESSION->add_history_entry();

$SMARTY->assign('usergroup', $usergroup);
$SMARTY->assign('users', $users);
$SMARTY->assign('userscount', $userscount);
$SMARTY->assign('membersnetid', $membersnetid ?? 0);
$SMARTY->assign('othersnetid', $othersnetid ?? 0);
$SMARTY->display('user/usergroupinfo.html');
