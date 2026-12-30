<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

header('Content-Type: application/json');

if (!isset($_GET['netlinkid'], $_GET['srcdevid'], $_GET['dstdevid'], $_GET['points'])) {
    die('Missed some request parameters!');
}

$netlinkid = intval($_GET['netlinkid']);
$srcdevid = intval($_GET['srcdevid']);
$dstdevid = intval($_GET['dstdevid']);
$points = json_decode($_GET['points'], true);

if (empty($netlinkid) || empty($points) || !is_array($points)) {
    die('Some request parameters have invalid format!');
}

$DB->BeginTrans();

$DB->Execute('DELETE FROM netlinkpoints WHERE netlinkid = ?', array($netlinkid));

$points = array_slice($points, 1, count($points) - 2);

foreach ($points as $point) {
    $DB->Execute(
        'INSERT INTO netlinkpoints (netlinkid, longitude, latitude) VALUES (?, ?, ?)',
        array(
            $netlinkid,
            str_replace(',', '.', $point['lon']),
            str_replace(',', '.', $point['lat']),
        )
    );
}

$DB->CommitTrans();

die('[]');
