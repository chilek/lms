<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Select customer');

$p = $_GET['p'] ?? '';

if (!$p || $p == 'main') {
    $SMARTY->assign('js', 'var targetfield = window.parent.targetfield;');
}

if (isset($_POST['searchcustomer']) && $_POST['searchcustomer']) {
    $search = $_POST['searchcustomer'];

    $where_cust = 'AND (' . (intval($search) ? 'c.id = ' . intval($search) . ' OR' : '')
            . '    ten LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR ssn LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR icn LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR rbe LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR regon LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR UPPER(' . $DB->Concat('lastname', "' '", 'c.name') . ') LIKE UPPER(' . $DB->Escape('%' . $search . '%') . ')'
            . ' OR UPPER(address) LIKE UPPER(' . $DB->Escape('%' . $search . '%') . ')) ';

    $SMARTY->assign('searchcustomer', $search);
}

if (isset($_POST['searchnode']) && $_POST['searchnode']) {
    $search = $_POST['searchnode'];

    $where_node = 'AND (' . (intval($search) ? 'vnodes.id = ' . intval($search) . ' OR ' : '')
            . '    INET_NTOA(ipaddr) LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR INET_NTOA(ipaddr_pub) LIKE ' . $DB->Escape('%' . $search . '%')
            . ' OR UPPER(mac) LIKE UPPER(' . $DB->Escape('%' . $search . '%') . ')'
            . ' OR UPPER(vnodes.location) LIKE UPPER(' . $DB->Escape('%' . $search . '%') . ')'
            . ' OR UPPER(vnodes.name) LIKE UPPER(' . $DB->Escape('%' . $search . '%') . ')) ';

    $SMARTY->assign('searchnode', $search);
}

if (isset($where_node) || isset($where_cust)) {
    if ($customerlist = $DB->GetAll('SELECT DISTINCT c.id, address, zip, city, cc.email, ssn,
					' . $DB->Concat('UPPER(c.lastname)', "' '", 'c.name') . ' AS customername,
					(SELECT SUM(value) FROM cash WHERE customerid = c.id) AS balance
				FROM customerview c
				LEFT JOIN customermailsview cc ON cc.customerid = c.id '
                . (isset($where_node) ? 'LEFT JOIN vnodes ON (c.id = ownerid) ' : '')
                . 'WHERE deleted = 0 '
                . ($where_cust ?? '')
                . ($where_node ?? '')
                . (isset($where_cust) ? 'UNION 
					SELECT DISTINCT c.id, address, zip, city, cc.email, ssn, 
					' . $DB->Concat('UPPER(c.lastname)', "' '", 'c.name') . ' AS customername,
					(SELECT SUM(value) FROM cash WHERE customerid = c.id) AS balance 
					FROM customerview c
					JOIN customermailsview cc ON cc.customerid = c.id 
					WHERE deleted = 0 AND UPPER(cc.email) LIKE UPPER(' . $DB->Escape('%' . $search . '%') . ')' : '')
                . 'ORDER BY customername LIMIT 15')) {
        foreach ($customerlist as $idx => $row) {
            $customerlist[$idx]['nodes'] = $DB->GetAll('SELECT id, name, mac, inet_ntoa(ipaddr) AS ip, inet_ntoa(ipaddr_pub) AS ip_pub FROM vnodes 
									WHERE ownerid=? ORDER BY name', array($row['id']));
        }
    }

    $SMARTY->assign('customerlist', $customerlist);
}

$SMARTY->assign('part', $p);
$SMARTY->display('choose/choosecustomer.html');
