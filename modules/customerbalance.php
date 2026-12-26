<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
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
