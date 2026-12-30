<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$nodeid = intval($_POST['nodeid'] ?? 0);
if (empty($nodeid) && isset($_GET['netid'])) {
    $nodeid = intval($DB->GetOne('SELECT nodeid FROM routednetworks WHERE netid = ?', array(intval($_GET['netid']))));
} elseif (empty($nodeid) && isset($_POST['routednetwork']) && is_array($_POST['routednetwork'])) {
    $nodeid = intval($DB->GetOne('SELECT nodeid FROM routednetworks WHERE netid = ?', array(intval(reset($_POST['routednetwork'])))));
}
$ownerId = $LMS->GetNodeOwner($nodeid);
if (empty($ownerId)) {
    $ownerId = $DB->GetOne(
        'SELECT nd.ownerid FROM netdevices nd
        JOIN nodes n ON n.netdev = nd.id AND n.ownerid IS NULL
        WHERE n.id = ?',
        array($nodeid)
    );
}
if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

switch ($_GET['action']) {
    case 'add':
        $LMS->addNodeRoutedNetworks(array(
            'nodeid' => $_POST['nodeid'],
            'networks' => $_POST['routednetworkid'],
            'comment' => $_POST['routednetworkcomment'],
        ));
        break;

    case 'delete':
        if (isset($_GET['netid'])) {
            $networks = array($_GET['netid']);
        } elseif (isset($_POST['routednetwork']) && is_array($_POST['routednetwork'])) {
            $networks = $_POST['routednetwork'];
        }
        $LMS->deleteNodeRoutedNetworks(array(
            'nodeid' => $_POST['nodeid'],
            'networks' => $networks
        ));
        break;
}

$SESSION->redirect_to_history_entry();
