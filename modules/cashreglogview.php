<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetCashLog($order = 'time,asc', $regid = 0)
{
    global $DB;

    [$order, $direction] = sscanf($order, '%[^,],%s');

    ($direction != 'desc') ? $direction = 'asc' : $direction = 'desc';

    switch ($order) {
        case 'value':
            $sqlord = " ORDER BY value $direction";
            break;
        case 'snapshot':
            $sqlord = " ORDER BY snapshot $direction";
            break;
        case 'description':
            $sqlord = " ORDER BY description $direction";
            break;
        case 'username':
            $sqlord = " ORDER BY username $direction";
            break;
        default:
            $sqlord = " ORDER BY time $direction";
            break;
    }

    $list = $DB->GetAll(
        'SELECT cashreglog.id, time, value, description,
				    snapshot, userid, vusers.name AS username
			    FROM cashreglog
			    LEFT JOIN vusers ON (userid = vusers.id)
			    WHERE regid = ?
			    ' . ($sqlord != '' ? $sqlord : ''),
        array($regid)
    );

    $list['total'] = empty($list) ? 0 : count($list);
    $list['order'] = $order;
    $list['direction'] = $direction;

    return $list;
}

if (!isset($_GET['o'])) {
    $SESSION->restore('crlo', $o);
} else {
    $o = $_GET['o'];
}
$SESSION->save('crlo', $o);

if (!isset($_GET['regid'])) {
    $SESSION->restore('crlr', $regid);
} else {
    $regid = intval($_GET['regid']);
}
$SESSION->save('crlr', $regid);

if (!$regid) {
        $SESSION->redirect('?m=cashreglist');
}

if (! $DB->GetOne('SELECT rights FROM cashrights WHERE userid=? AND regid=?', array(Auth::GetCurrentUser(), $regid))) {
        $SMARTY->display('noaccess.html');
        $SESSION->close();
        die;
}

$cashreglog = GetCashLog($o, $regid);

$listdata['total'] = $cashreglog['total'];
$listdata['order'] = $cashreglog['order'];
$listdata['direction'] = $cashreglog['direction'];
$listdata['regid'] = $regid;

unset($cashreglog['total']);
unset($cashreglog['order']);
unset($cashreglog['direction']);

if ($SESSION->is_set('crlp') && !isset($_GET['page'])) {
    $SESSION->restore('crlp', $_GET['page']);
}

$page = (!isset($_GET['page']) ? 1 : $_GET['page']);
$pagelimit = ConfigHelper::getConfig('phpui.cashreglog_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;

$SESSION->save('crlp', $page);

$SESSION->add_history_entry();

$layout['pagetitle'] = trans('Cash History of Registry:') .
        ' <a href="?m=receiptlist&regid=' . $regid . '">' . htmlspecialchars($DB->GetOne('SELECT name FROM cashregs WHERE id = ?', array($regid))) . '</a>';

$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('page', $page);
$SMARTY->assign('start', $start);
$SMARTY->assign('cashreglog', $cashreglog);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('cash/cashreglogview.html');
