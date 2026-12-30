<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('User Groups List');

$usergrouplist = $LMS->UsergroupGetList();

if (empty($usergrouplist)) {
    $listdata['total'] = $listdata['totalcount'] = 0;
} else {
    $listdata['total'] = $usergrouplist['total'];
    $listdata['totalcount'] = $usergrouplist['totalcount'];
    unset($usergrouplist['total'], $usergrouplist['totalcount']);
}

$SMARTY->assign('usergrouplist', $usergrouplist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('user/usergrouplist.html');
