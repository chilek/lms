<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$nodes = $DB->GetAll('SELECT n.id, n.name, n.mac,
        inet_ntoa(n.ipaddr) AS ip, inet_ntoa(n.ipaddr_pub) AS ip_pub,
        n.access, n.warning, n.info, n.lastonline
    FROM vnodes n
    JOIN ewx_stm_nodes s ON (s.nodeid = n.id)
    JOIN ewx_stm_channels c ON (s.channelid = c.id)
    WHERE c.cid = ?
        AND (n.ownerid IS NULL OR n.ownerid IN (SELECT id FROM customerview))', [intval($_GET['id'])]);

if ($nodes) {
    foreach ($nodes as $idx => $row) {
        $nodes[$idx]['lastonlinedate'] = lastonline_date($row['lastonline']);
    }
}

$SMARTY->assign('customernodes', $nodes);
$SMARTY->display('node/nodelistshort.html');
