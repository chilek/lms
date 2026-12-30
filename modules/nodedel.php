<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$nodeid = intval($_GET['id']);

if (empty($nodeid) || !$LMS->NodeExists($nodeid)) {
    $SESSION->redirect_to_history_entry();
} else {
    $owner = $LMS->GetNodeOwner($nodeid);

    $plugin_data = array(
        'id'        => $nodeid,
        'ownerid'   => $owner,
    );
    $LMS->ExecHook('node_del_before', $plugin_data);

    $LMS->executeHook('nodedel_before_submit', $plugin_data);

    $LMS->DeleteNode($nodeid);
    $LMS->CleanupProjects();

    $LMS->ExecHook('node_del_after', $plugin_data);

    $LMS->executeHook('nodedel_after_submit', $plugin_data);

    $SESSION->redirect_to_history_entry('?m=customerinfo&id=' . $owner);
}
