<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$ownerid = $_GET['ownerid'] ?? 0;
$access  = isset($_GET['access']) ? 1 : 0;
$id      = $_GET['id'] ?? 0;

// All customer's nodes
if ($ownerid && is_scalar($ownerid) && $LMS->checkUserCustomerPermission($ownerid)) {
    $res = $LMS->NodeSetU($ownerid, $access);

    if ($res) {
        $data = array('ownerid' => $ownerid, 'access' => $access);
        $LMS->ExecHook('node_set_after', $data);

        $LMS->executeHook('nodeset_after_submit', $data);
    }

    $backid = $ownerid;
    $redir = $SESSION->remove_history_entry();
    if ($SESSION->get('lastmodule') == 'customersearch') {
        $redir .= '&search=1';
    }

    $SESSION->redirect('?' . $redir . '#' . $backid);
}

// One node
if ($id && $LMS->NodeExists($id)) {
    $res = $LMS->NodeSet($id);
    $backid = $id;

    if ($res) {
        $data = array('nodeid' => $id);
        $LMS->ExecHook('node_set_after', $data);

        $LMS->executeHook('nodeset_after_submit', $data);
    }
} else if (!empty($_POST['marks'])) {
// Selected nodes
    $nodes = array();
    foreach ($_POST['marks'] as $id) {
        if ($LMS->NodeExists($id) && $LMS->NodeSet($id, $access)) {
            $nodes[] = $id;
        }
    }
    if (!empty($nodes)) {
        $data = array('nodes' => $nodes);
        $LMS->ExecHook('node_set_after', $data);

        $LMS->executeHook('nodeset_after_submit', $data);
    }
}

if (!empty($_GET['shortlist'])) {
    $SESSION->redirect('?m=nodelistshort&id=' . $LMS->GetNodeOwner($id));
} else {
    $SESSION->redirect('?' . $SESSION->remove_history_entry() . (isset($backid) ? '#' . intval($backid) : ''));
}
