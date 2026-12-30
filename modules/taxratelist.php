<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetTaxRateList($order = 'name,asc')
{
    global $DB;

    if (empty($order)) {
        $order = 'name,asc';
    }

    [$order, $direction] = sscanf($order, '%[^,],%s');

    ($direction != 'desc') ? $direction = 'asc' : $direction = 'desc';

    switch ($order) {
        case 'id':
            $sqlord = " ORDER BY id $direction";
            break;
        case 'label':
            $sqlord = " ORDER BY label $direction";
            break;
        default:
            $sqlord = " ORDER BY value $direction";
            break;
    }

    $list = $DB->GetAll('SELECT * FROM taxes' . ($sqlord != '' ? $sqlord : ''));

    $list['total'] = empty($list) ? 0 : count($list);
    $list['order'] = $order;
    $list['direction'] = $direction;

    return $list;
}

if (!isset($_GET['o'])) {
    $SESSION->restore('trlo', $o);
} else {
    $o = $_GET['o'];
}
$SESSION->save('trlo', $o);

$layout['pagetitle'] = trans('Tax Rates List');

$taxratelist = GetTaxRateList($o);

$listdata['total'] = $taxratelist['total'];
$listdata['order'] = $taxratelist['order'];
$listdata['direction'] = $taxratelist['direction'];
unset($taxratelist['total']);
unset($taxratelist['order']);
unset($taxratelist['direction']);

if ($SESSION->is_set('trlp') && !isset($_GET['page'])) {
    $SESSION->restore('trlp', $_GET['page']);
}

$page = (!isset($_GET['page']) ? 1 : $_GET['page']);
$pagelimit = ConfigHelper::getConfig('phpui.taxratelist_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;

$SESSION->save('trlp', $page);

$SESSION->add_history_entry();

$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('page', $page);
$SMARTY->assign('start', $start);
$SMARTY->assign('taxratelist', $taxratelist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('taxrate/taxratelist.html');
