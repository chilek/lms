<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$customernodes = $LMS->GetCustomerNodes($_GET['id']);

$SMARTY->assign('customernodes', $customernodes);
$SMARTY->display('node/nodelistshort.html');
