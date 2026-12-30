<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$action = $_GET['action'] ?? '';

$checkNodeOwner = function ($nodeid) use ($DB, $LMS) {
    $ownerId = $DB->GetOne('SELECT ownerid FROM nodes WHERE id = ?', array(intval($nodeid)));
    return empty($ownerId) || $LMS->checkUserCustomerPermission($ownerId);
};

if ($action == 'delete') {
    $nodegroupids = isset($_GET['nodegroupid']) ? array($_GET['nodegroupid']) : ($_POST['markednodegroupid'] ?? array());
    if ($LMS->NodeExists($_GET['id'])) {
        if (!$checkNodeOwner($_GET['id'])) {
            access_denied();
        }
        foreach (Utils::filterIntegers((array) $nodegroupids) as $nodegroupid) {
            $LMS->deleteNodeGroupAssignment(array(
                'nodeid' => $_GET['id'],
                'nodegroupid' => $nodegroupid,
            ));
        }
    }
} elseif ($action == 'add') {
    $nodegroupids = Utils::filterIntegers((array) ($_POST['nodegroupid'] ?? array()));
    if ($nodegroupids && $LMS->NodeExists($_GET['id'])) {
        if (!$checkNodeOwner($_GET['id'])) {
            access_denied();
        }
        $groups = $DB->GetCol('SELECT id FROM nodegroups WHERE id IN ?', array($nodegroupids));
        foreach ($groups ?: array() as $nodegroupid) {
            $LMS->addNodeGroupAssignment(array(
                'nodeid' => $_GET['id'],
                'nodegroupid' => $nodegroupid,
            ));
        }
    }
} elseif (!empty($_POST['marks']) && $DB->GetOne('SELECT id FROM nodegroups WHERE id = ?', array(intval($_GET['groupid'])))) {
    foreach ($_POST['marks'] as $mark) {
        if (!$LMS->NodeExists($mark) || !$checkNodeOwner($mark)) {
            continue;
        }
        if ($action == 'unsetgroup') {
            $LMS->deleteNodeGroupAssignment(array(
                'nodeid' => $mark,
                'nodegroupid' => intval($_GET['groupid']),
            ));
        } elseif ($action == 'setgroup') {
            $LMS->addNodeGroupAssignment(array(
                'nodeid' => $mark,
                'nodegroupid' => intval($_GET['groupid']),
            ));
        }
    }
} elseif (isset($_POST['nodeassignments']) && $DB->GetOne('SELECT id FROM nodegroups WHERE id = ?', array($_GET['id']))) {
    $oper = $_POST['oper'];
    $nodeassignments = $_POST['nodeassignments'];

    if (isset($nodeassignments['gmnodeid']) && $oper=='0') {
        foreach ($nodeassignments['gmnodeid'] as $nodeid) {
            if ($LMS->NodeExists($nodeid) && $checkNodeOwner($nodeid)) {
                $LMS->deleteNodeGroupAssignment(array('nodegroupid' => $_GET['id'], 'nodeid' => $nodeid));
            }
        }
    } elseif (isset($nodeassignments['mnodeid']) && $oper=='1') {
        foreach ($nodeassignments['mnodeid'] as $nodeid) {
            if ($LMS->NodeExists($nodeid) && $checkNodeOwner($nodeid)) {
                $LMS->addNodeGroupAssignment(array('nodegroupid' => $_GET['id'], 'nodeid' => $nodeid));
            }
        }
    } elseif (isset($nodeassignments['membersnetid']) && $oper=='2') {
        $SESSION->redirect(
            '?' . preg_replace('/&membersnetid=[0-9]+/', '', $SESSION->remove_history_entry())
            . '&membersnetid=' . $nodeassignments['membersnetid']
        );
    } elseif (isset($nodeassignments['othersnetid']) && $oper=='3') {
        $SESSION->redirect(
            '?' . preg_replace('/&othersnetid=[0-9]+/', '', $SESSION->remove_history_entry())
            . '&othersnetid=' . $nodeassignments['othersnetid']
        );
    }
}

$SESSION->redirect_to_history_entry();
