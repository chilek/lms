<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!($id = $DB->GetOne('SELECT id FROM nodegroups WHERE id = ?', array(intval($_GET['id']))))) {
    $SESSION->redirect('?m=nodegrouplist');
}

if (isset($_GET['membersnetid']) && $membersnetid = $_GET['membersnetid']) {
    if (!$LMS->NetworkExists($membersnetid)) {
        $SESSION->redirect('?m=nodegrouplist');
    }
}

if (isset($_GET['othersnetid']) && $othersnetid = $_GET['othersnetid']) {
    if (!$LMS->NetworkExists($othersnetid)) {
        $SESSION->redirect('?m=nodegrouplist');
    }
}

$nodegroup = $LMS->GetNodeGroup($id, $membersnetid ?? 0);
$nodes = $LMS->GetNodesWithoutGroup($id, $othersnetid ?? 0);
$nodescount = empty($nodes) ? 0 : count($nodes);

$layout['pagetitle'] = trans('Group Info: $a', $nodegroup['name']);

$SESSION->add_history_entry();

$SMARTY->assign('nodegroup', $nodegroup);
$SMARTY->assign('nodes', $nodes);
$SMARTY->assign('nodescount', $nodescount);
$SMARTY->assign('networks', $LMS->GetNetworks());
$SMARTY->assign('membersnetid', $membersnetid ?? 0);
$SMARTY->assign('othersnetid', $othersnetid ?? 0);

$SMARTY->display('node/nodegroupinfo.html');
