<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$channelid = intval($_GET['id']);

if ($channelid) {
    $where = 'WHERE d.channelid = ' . $channelid;
} else { // default channel
    $where = 'WHERE d.id IN (SELECT netdev
        FROM nodes
        WHERE netdev IS NOT NULL AND id IN (
            SELECT nodeid
            FROM ewx_stm_nodes
            WHERE channelid IN (SELECT id FROM ewx_stm_channels
                WHERE cid = 0)))';
}

$devices = $DB->GetAll('SELECT d.id, d.name, d.producer,
        d.model, d.location
    FROM netdevices d ' . $where);

$SMARTY->assign('devices', $devices);
$SMARTY->display('netdev/netdevlistshort.html');
