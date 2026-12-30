<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Select netdevice');

$p = $_GET['p'] ?? '';

if (!$p || $p == 'main') {
    $SMARTY->assign('js', 'var targetfield = window.parent.targetfield;');
}

if (isset($_POST['searchnodedev']) && $_POST['searchnodedev']) {
    $search = $_POST['searchnodedev'];
    $netdevices = $DB->GetAll('SELECT
											n.id, n.name, n.lastonline, inet_ntoa(n.ipaddr) as ipaddr, inet_ntoa(n.ipaddr_pub) as ipaddr_pub,
											c.name as customername, c.lastname, c.street, c.building, c. apartment
										FROM
											nodes n
										LEFT JOIN customerview c ON n.ownerid = c.id
										WHERE
											(n.name ?LIKE? ' . $DB->Escape('%' . $search . '%') . ' OR
											inet_ntoa(n.ipaddr) ?LIKE? ' . $DB->Escape('%' . $search . '%') . ' OR
											inet_ntoa(n.ipaddr_pub) ?LIKE? ' . $DB->Escape('%' . $search . '%') . ')
											AND n.netdev IS NULL
											AND (n.ownerid IS NULL OR c.id IS NOT NULL)
										ORDER BY
											n.name');

    $SMARTY->assign('searchnodedev', $search);
    $SMARTY->assign('netdevices', $netdevices);
}

$SMARTY->assign('part', $p);
$SMARTY->display('choose/choosenodedevice.html');
