<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$db = $_GET['db'] ?? '';

if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $db)) {
    $SESSION->redirect('?m=dblist');
}

$basename = 'lms-' . $db;

if (@file_exists(ConfigHelper::getConfig('directories.backup_dir') . '/' . $basename . '.sql')) {
    $filename = $basename . '.sql';
    @unlink(ConfigHelper::getConfig('directories.backup_dir') . '/' . $filename);
} elseif ((extension_loaded('zlib')) && ((@file_exists(ConfigHelper::getConfig('directories.backup_dir') . '/' . $basename . '.sql.gz')))) {
    $filename = $basename . '.sql.gz';
    @unlink(ConfigHelper::getConfig('directories.backup_dir') . '/' . $filename);
}
if (isset($filename) && $SYSLOG) {
    $SYSLOG->AddMessage(SYSLOG::RES_DBBACKUP, SYSLOG::OPER_DELETE, array('filename' => $filename));
}

$SESSION->redirect('?m=dblist');
