<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('IP Networks');

$search = array(
    'count' => true,
);

$search['total'] = intval($LMS->GetNetworkList($search));

if (isset($_GET['page'])) {
    $search['page'] = intval($_GET['page']);
} elseif ($SESSION->is_set('netlist_page')) {
    $SESSION->restore('netlist_page', $search['page']);
} else {
    $search['page'] = 1;
}
$SESSION->save('netlist_page', $search['page']);

$search['limit'] = intval(ConfigHelper::getConfig('phpui.networklist_pagelimit', $search['total']));
$search['offset'] = ($search['page'] - 1) * $search['limit'];
$search['count'] = false;

if (isset($_GET['o'])) {
    $search['order'] = $_GET['o'];
}
$netlist = $LMS->GetNetworkList($search);

$pagination = LMSPaginationFactory::getPagination(
    $search['page'],
    $search['total'],
    $search['limit'],
    ConfigHelper::checkConfig('phpui.short_pagescroller')
);

$listdata['size'] = $netlist['size'];
$listdata['assigned'] = $netlist['assigned'];
$listdata['online'] = $netlist['online'];
$listdata['order'] = $netlist['order'];
$listdata['direction'] = $netlist['direction'];

unset($netlist['assigned']);
unset($netlist['size']);
unset($netlist['online']);
unset($netlist['order']);
unset($netlist['direction']);

$listdata['total'] = empty($netlist) ? 0 : count($netlist);

$SMARTY->assign('pagination', $pagination);
$SMARTY->assign('listdata', $listdata);
$SMARTY->assign('netlist', $netlist);
$SMARTY->assign('search', false);
$SMARTY->display('net/netlist.html');
