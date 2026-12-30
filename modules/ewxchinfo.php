<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$cid = intval($_GET['id']);

if ($cid) {
    $channel = $DB->GetRow('SELECT c.*, c2.id AS cid
        FROM ewx_channels c
        LEFT JOIN ewx_stm_channels c2 ON (c.id = c2.cid)
        WHERE c.id = ?', array($cid));
} else {
    $channel = $DB->GetRow('SELECT 0 AS id, ch.upceil, ch.downceil,
        ch.halfduplex, ch.id AS cid
        FROM ewx_stm_channels ch
        WHERE ch.cid = 0');
}

if (!$channel) {
    $SESSION->redirect('?m=ewxchlist');
}

$layout['pagetitle'] = trans('Info Channel: $a', htmlspecialchars($channel['name']));

$SESSION->add_history_entry();

if ($channel['id']) {
    $channel['devices'] = $DB->GetAll('SELECT nd.id, nd.name, location,
        (SELECT COUNT(*) FROM vnodes WHERE netdev = nd.id AND ownerid IS NOT NULL) AS nodes
	    FROM netdevices nd
	    LEFT JOIN vaddresses a ON a.id = nd.address_id
    	WHERE channelid = ? ORDER BY nd.name', array($channel['id']));

    $channel['freedevices'] = $DB->GetAll('SELECT nd.id, nd.name, location, producer
	    FROM netdevices nd
	    LEFT JOIN vaddresses a ON a.id = nd.address_id
    	WHERE channelid IS NULL ORDER BY nd.name');
} else {
    // default channel
    $channel['devices'] = $DB->GetAll('SELECT nd.id, nd.name, location,
        (SELECT COUNT(*) FROM vnodes WHERE netdev = nd.id AND ownerid IS NOT NULL) AS nodes
	    FROM netdevices nd
	    LEFT JOIN vaddresses a ON a.id = nd.address_id
	    WHERE nd.id IN (
            SELECT netdev
            FROM vnodes
            WHERE netdev IS NOT NULL AND id IN (
                SELECT nodeid
                FROM ewx_stm_nodes
                WHERE channelid IN (SELECT id FROM ewx_stm_channels
                    WHERE cid = 0)))
	    ORDER BY nd.name', array($channel['id']));
}

$channel['devcnt'] = count($channel['devices']);
$channel['nodecnt'] = $DB->GetOne('SELECT COUNT(*) FROM ewx_stm_nodes n
    WHERE channelid = ?', array($channel['cid']));

$SMARTY->assign('channel', $channel);
$SMARTY->display('ewxch/ewxchinfo.html');
