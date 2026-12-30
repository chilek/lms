<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$statelist = $DB->GetAll('SELECT * FROM states ORDER BY name');
$listdata['total'] = empty($statelist) ? 0 : count($statelist);

if ($SESSION->is_set('cslp') && !isset($_GET['page'])) {
    $SESSION->restore('cslp', $_GET['page']);
}

$page = (!isset($_GET['page']) ? 1 : $_GET['page']);
$pagelimit = ConfigHelper::getConfig('phpui.statelist_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;

$SESSION->save('cslp', $page);

$layout['pagetitle'] = trans('States List');

$SESSION->add_history_entry();

$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('page', $page);
$SMARTY->assign('start', $start);
$SMARTY->assign('statelist', $statelist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('state/statelist.html');
