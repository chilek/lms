<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Select gps coordinates');

$p = $_GET['p'] ?? '';
$js = '';

if (!$p) {
    $js = 'var targetfield1 = window.parent.targetfield1;';
    $js .= 'var targetfield2 = window.parent.targetfield2;';
} elseif ($p == 'main') {
    $js = 'var targetfield1 = window.parent.targetfield1;';
    $js .= 'var targetfield2 = window.parent.targetfield2;';

    include(MODULES_DIR . '/map.inc.php');
}

$SMARTY->assign('part', $p);
$SMARTY->assign('js', $js);
$SMARTY->display('choose/choosegpscoords.html');
