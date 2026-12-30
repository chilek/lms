<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Select network device');

$p = $_GET['p'] ?? '';
$js = '';

if (!$p) {
    $js = 'var targetfield = window.parent.targetfield;';
} elseif ($p == 'main') {
    $js = 'var targetfield = window.parent.targetfield;';

    include(MODULES_DIR . '/map.inc.php');
}

$SMARTY->assign('part', $p);
$SMARTY->assign('js', $js);
$SMARTY->display('choose/choosenetdevfrommap.html');
