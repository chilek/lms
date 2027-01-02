<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Select node');

$p = $_GET['p'] ?? '';
$js = '';
$customerid = intval($_GET['id']);

if (!$p || $p == 'main') {
        $SMARTY->assign('js', 'var targetfield = window.parent.targetfield;');
}

$SMARTY->assign('customerid', $customerid);
$SMARTY->assign('part', $p);
$SMARTY->assign('nodelist', $LMS->checkUserCustomerPermission($customerid) ? $LMS->GetCustomerNodes($customerid) : []);
$SMARTY->display('choose/choosenode.html');
