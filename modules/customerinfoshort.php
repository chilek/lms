<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

$customerinfo = $LMS->GetCustomer($id, true);
if (empty($customerinfo)) {
    die;
}

$customergroups = $LMS->CustomergroupGetForCustomer($id);

$SMARTY->assign('customergroups', $customergroups);
$SMARTY->assign('customerinfo', $customerinfo);

$SMARTY->display('customer/customerinfoshort.html');
