<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$typelist = array_filter(
    $DOCTYPES,
    function ($name, $idx) {
        return $idx < 0;
    },
    ARRAY_FILTER_USE_BOTH
);

if ($SESSION->is_set('dtlp') && !isset($_GET['page'])) {
    $SESSION->restore('dtlp', $_GET['page']);
}

$listdata['total'] = count($typelist);

$page = (!isset($_GET['page']) ? 1 : $_GET['page']);
$pagelimit = ConfigHelper::getConfig('phpui.documenttypes_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;

$SESSION->save('dtlp', $page);

$layout['pagetitle'] = trans('Document Types List');

$SESSION->add_history_entry();

$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('page', $page);
$SMARTY->assign('start', $start);
$SMARTY->assign('listdata', $listdata);
$SMARTY->assign('typelist', $typelist);
$SMARTY->display('document/documenttypes.html');
