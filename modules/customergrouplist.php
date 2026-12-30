<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Customer Groups List');

$customergrouplist = $LMS->CustomergroupGetList();

if (empty($customergrouplist)) {
    $listdata['total'] = $listdata['totalcount'] = 0;
} else {
    $listdata['total'] = $customergrouplist['total'];
    $listdata['totalcount'] = $customergrouplist['totalcount'];
    unset($customergrouplist['total'], $customergrouplist['totalcount']);
}

$SMARTY->assign('customergrouplist', $customergrouplist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('customer/customergrouplist.html');
