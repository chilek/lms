<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if ($_GET['ownerid'] && $LMS->CustomerExists($_GET['ownerid'])) {
    $customerid = intval($_GET['ownerid']);
    include(MODULES_DIR.'/customer.inc.php');
}

$layout['pagetitle'] = trans('Nodes Scanning');

$SESSION->add_history_entry();

$LMS->InitXajax();
$SMARTY->assign('xajax', $LMS->RunXajax());

$SMARTY->assign('nodes', $LMS->ScanNodes());
$SMARTY->display('node/nodescan.html');
