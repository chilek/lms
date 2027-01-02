<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
if (!$LMS->CustomerExists($id) || !$LMS->checkUserCustomerPermission($id)) {
    $SESSION->redirect('?m=customerlist');
}

$SESSION->add_history_entry();

$customername = $LMS->GetCustomerName($id);

$layout['pagetitle'] = trans('Customer Balance: $a', '<a href="?m=customerinfo&id=' . $id . '">' . htmlspecialchars($customername) . '</a>');

if (isset($_GET['aggregate_documents'])) {
    $aggregate_documents = !empty($_GET['aggregate_documents']);
} else {
    $aggregate_documents = ConfigHelper::checkConfig('phpui.aggregate_documents');
}

$SMARTY->assign('aggregate_documents', $aggregate_documents);
$SMARTY->assign('balancelist', $LMS->GetCustomerBalanceList($id, null, 'ASC', $aggregate_documents));
$SMARTY->assign('taxeslist', $LMS->GetTaxes());
$SMARTY->assign('customername', $customername);
$SMARTY->assign('objectid', $id);

$customerid = $id;
include(MODULES_DIR . DIRECTORY_SEPARATOR . 'customerinvoicesend.inc.php');

$SMARTY->display('customer/customerbalance.html');
