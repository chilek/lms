<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = !empty($_GET['id']) ? $_GET['id'] : null;

if (!$id || !$LMS->CustomergroupExists($id)) {
    $SESSION->redirect('?m=customergrouplist');
}

if (isset($_GET['membersnetid']) && $membersnetid = $_GET['membersnetid']) {
    if (!$LMS->NetworkExists($membersnetid)) {
        $SESSION->redirect('?m=customergrouplist');
    }
}

if (isset($_GET['othersnetid']) && $othersnetid = $_GET['othersnetid']) {
    if (!$LMS->NetworkExists($othersnetid)) {
        $SESSION->redirect('?m=customergrouplist');
    }
}

$customergroup = $LMS->CustomergroupGet($id, $membersnetid ?? 0);
$customers = $LMS->GetCustomerWithoutGroupNames($id, $othersnetid ?? 0);
$customerscount = empty($customers) ? 0 : count($customers);

$layout['pagetitle'] = trans('Group Info: $a', htmlspecialchars($customergroup['name']));

$SESSION->add_history_entry();

$SMARTY->assign('customergroup', $customergroup);
$SMARTY->assign('customers', $customers);
$SMARTY->assign('customerscount', $customerscount);
$SMARTY->assign('networks', $LMS->GetNetworks());
$SMARTY->assign('membersnetid', $membersnetid ?? 0);
$SMARTY->assign('othersnetid', $othersnetid ?? 0);
$SMARTY->display('customer/customergroupinfo.html');
