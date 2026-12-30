<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */


$invprojectlist = $LMS->GetProjects();

$listdata['total'] = is_array($invprojectlist) ? count($invprojectlist) : 0;

if ($SESSION->is_set('ciplp') && !isset($_GET['page'])) {
        $SESSION->restore('ciplp', $_GET['page']);
}

$page = (!isset($_GET['page']) ? 1 : $_GET['page']);
$pagelimit = ConfigHelper::getConfig('phpui.invprojectlist_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;

$SESSION->save('ciplp', $page);

$layout['pagetitle'] = trans('Investment projects list');

$SESSION->add_history_entry();

$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('page', $page);
$SMARTY->assign('start', $start);
$SMARTY->assign('invprojectlist', $invprojectlist);
$SMARTY->assign('divisions', $LMS->GetDivisions());
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('invproject/invprojectlist.html');
