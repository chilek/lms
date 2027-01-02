<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->checkUserCustomerPermission(intval($_GET['id']))) {
    access_denied();
}

$customernodes = $LMS->GetCustomerNodes($_GET['id']);

$SMARTY->assign('customernodes', $customernodes);
$SMARTY->display('node/nodelistshort.html');
