#!/usr/bin/env php
<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$script_parameters = array(
    'from:' => 'f:',
    'to:' => 't:',
    'customerid:' => null,
);

$script_help = <<<EOF
-f, --from=<YYYY/MM/DD>         time period start;
-t, --to=<YYYY/MM/DD>           time period end;
    --customerid=<id>           narrow assigned to specified customer
EOF;

require_once('script-options.php');

$SYSLOG = SYSLOG::getInstance();

// Initialize Session, Auth and LMS classes

$SYSLOG = null;
$AUTH = null;
$LMS = new LMS($DB, $AUTH, $SYSLOG);

$customerid = isset($options['customerid']) && intval($options['customerid']) ? $options['customerid'] : null;

if (isset($options['from'])) {
    [$year, $month, $day] = explode('/', $options['from']);
    $from = mktime(0, 0, 0, $month, $day, $year);
} else {
    $from = mktime(0, 0, 0);
}

if (isset($options['to'])) {
    [$year, $month, $day] = explode('/', $options['to']);
    $to = mktime(23, 59, 59, $month, $day, $year) + 1;
} else {
    $to = mktime(23, 59, 59) + 1;
}

$docids = $DB->GetCol(
    "SELECT id
    FROM documents
    WHERE " . ($customerid ? 'customerid = ' . $customerid . ' AND ' : '') . "
    type < 0 AND cdate >= ? AND cdate < ?",
    array($from, $to)
);

if (empty($docids)) {
    if ($quiet) {
        die;
    } else {
        die('No documents to archive!' . PHP_EOL);
    }
}

if (!$quiet) {
    echo 'Archiving ' . count($docids) . ' documents ...' . PHP_EOL;
}

$LMS->ArchiveDocuments($docids);
