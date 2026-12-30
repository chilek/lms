<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetAliasList($order = 'login,asc', $customer = null, $domain = '')
{
    global $DB;

    if (!isset($order)) {
        $order = 'login,asc';
    }

    [$order, $direction] = sscanf($order, '%[^,],%s');

    ($direction != 'desc') ? $direction = 'asc' : $direction = 'desc';

    switch ($order) {
        case 'id':
            $sqlord = " ORDER BY a.id $direction";
            break;
        case 'domain':
            $sqlord = " ORDER BY domain $direction, a.login";
            break;
        default:
            $sqlord = " ORDER BY a.login $direction, domain";
            break;
    }

    $list = $DB->GetAll('SELECT a.id, a.login, d.name AS domain, domainid, s.accounts, s.forwards, s.cnt 
		FROM aliases a
		JOIN domains d ON (d.id = a.domainid)
		JOIN (SELECT COUNT(*) AS cnt, ' . $DB->GroupConcat('(SELECT ' . $DB->Concat('p.login', "'@'", 'pd.name') . ' 
			FROM passwd p 
			JOIN domains pd ON (p.domainid = pd.id) 
			WHERE p.id = aliasassignments.accountid)') . ' AS accounts, '
            . $DB->GroupConcat('CASE WHEN mail_forward <> \'\' THEN mail_forward ELSE NULL END') . ' AS forwards, 
			aliasid 
			FROM aliasassignments GROUP BY aliasid) s ON (a.id = s.aliasid)
		WHERE 1=1 AND (d.ownerid IS NULL OR d.ownerid IN (SELECT id FROM customerview))'
        . ($customer != '' ? ' AND d.ownerid = ' . intval($customer) : '')
        . ($domain != '' ? ' AND a.domainid = ' . intval($domain) : '')
        . ($sqlord != '' ? $sqlord : ''));

    $list['total'] = empty($list) ? 0 : count($list);
    $list['order'] = $order;
    $list['customer'] = $customer;
    $list['domain'] = $domain;
    $list['direction'] = $direction;

    return $list;
}

if (!isset($_GET['o'])) {
    $SESSION->restore('alo', $o);
} else {
    $o = $_GET['o'];
}
$SESSION->save('alo', $o);

if (!isset($_GET['u'])) {
    $SESSION->restore('alu', $u);
} else {
    $u = $_GET['u'];
}
$SESSION->save('alu', $u);

if (!isset($_GET['d'])) {
    $SESSION->restore('ald', $d);
} else {
    $d = $_GET['d'];
}
$SESSION->save('ald', $d);

if ($SESSION->is_set('allp') && !isset($_GET['page'])) {
    $SESSION->restore('allp', $_GET['page']);
}

$layout['pagetitle'] = trans('Aliases List');

$aliaslist = GetAliasList($o, $u, $d);

$listdata['total'] = $aliaslist['total'];
$listdata['order'] = $aliaslist['order'];
$listdata['direction'] = $aliaslist['direction'];
$listdata['customer'] = $aliaslist['customer'];
$listdata['domain'] = $aliaslist['domain'];

unset($aliaslist['total']);
unset($aliaslist['order']);
unset($aliaslist['kind']);
unset($aliaslist['customer']);
unset($aliaslist['domain']);
unset($aliaslist['direction']);

$page = (empty($_GET['page']) ? 1 : $_GET['page']);
$pagelimit = ConfigHelper::getConfig('phpui.aliaslist_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;

$SESSION->save('allp', $page);

$SESSION->add_history_entry();

$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('page', $page);
$SMARTY->assign('start', $start);
$SMARTY->assign('aliaslist', $aliaslist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->assign('customerlist', $LMS->GetCustomerNames());
$SMARTY->assign('domainlist', $DB->GetAll('SELECT id, name FROM domains WHERE ownerid IS NULL OR ownerid IN (SELECT id FROM customerview) ORDER BY name'));
$SMARTY->display('alias/aliaslist.html');
