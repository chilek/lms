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

if (isset($_GET['netdevid'])) {
    $netdevid = intval($_GET['netdevid']);
}

if (isset($_POST['searchnetdev']) && $_POST['searchnetdev']) {
    $search = $_POST['searchnetdev'];

    $netdevices = $DB->GetAll('
        SELECT n.id, n.name, va.location, n.producer, n.ports, n.ownerid, n.address_id
        FROM netdevices n
        LEFT JOIN vaddresses va ON n.address_id = va.id
        WHERE (n.name ?LIKE? ' . $DB->Escape('%' . $search . '%') . '
            OR va.location ?LIKE? ' . $DB->Escape('%' . $search . '%') . '
            OR n.producer ?LIKE? ' . $DB->Escape('%' . $search . '%') . '
            OR EXISTS (SELECT 1 FROM netdevicemacs WHERE netdevicemacs.netdevid = n.id AND netdevicemacs.mac ?LIKE? ' . $DB->Escape('%' . $search . '%') . '))
            ' . (isset($netdevid) ? ' AND n.id <> ' . intval($netdevid)
            . ' AND NOT EXISTS (SELECT n.id FROM netlinks WHERE (n.id = dst AND src = ' . intval($netdevid) . ')
                    OR (n.id = src AND dst = ' . intval($netdevid) . '))'
            : '') . '
		ORDER BY n.name');

    if ($netdevices) {
        foreach ($netdevices as $k => $nd) {
            $netdevices[$k]['ports'] = $nd['ports'] - $LMS->CountNetDevLinks($nd['id']);

            if (!empty($nd['ownerid']) && empty($nd['address_id']) && $LMS->checkUserCustomerPermission($nd['ownerid'])) {
                $netdevices[$k]['location'] = $LMS->getAddressForCustomerStuff($nd['ownerid']);
            }
        }
    }

    $SMARTY->assign('searchnetdev', $search);
    $SMARTY->assign('netdevices', $netdevices);
}

if (isset($netdevid)) {
    $SMARTY->assign('netdevid', $netdevid);
}
$SMARTY->assign('part', $p);
$SMARTY->display('choose/choosenetdevice.html');
