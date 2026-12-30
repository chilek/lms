<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Users List');

$divisionContext = $SESSION->get('division_context', true);
if (!isset($divisionContext)) {
    $divisionContext = $SESSION->get_persistent_setting('division_context');
    $SESSION->save('division_context', $divisionContext, true);
}
$SMARTY->assign('division_context', $divisionContext);
$layout['division'] = $divisionContext;

$superuser = (ConfigHelper::checkPrivilege('superuser') ? 1 : 0);

if ($SESSION->is_set('uldiv', true) && !isset($_GET['division'])) {
    $SESSION->restore('uldiv', $_GET['division'], true);
} elseif ($SESSION->is_set('uldiv') && !isset($_GET['division'])) {
    $SESSION->restore('uldiv', $_GET['division']);
}

$selectedDivision = $_GET['division'] ?? $divisionContext;

$userslist = (!empty($superuser) ? $LMS->GetUserList(array('divisions' => $selectedDivision, 'superuser' => 1)) : $LMS->GetUserList(array('divisions' => $selectedDivision)));
unset($userslist['total']);

$SESSION->save('uldiv', $selectedDivision);
$SESSION->save('uldiv', $selectedDivision, true);

$SESSION->add_history_entry();

$SMARTY->assign('userslist', $userslist);
$SMARTY->assign('selectedDivision', $selectedDivision);
$SMARTY->assign('superuser', $superuser);
$SMARTY->display('user/userlist.html');
