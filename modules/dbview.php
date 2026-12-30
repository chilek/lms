<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function readfile_chunked($filename, $retbytes = true)
{
    $chunksize = 1*(1024*1024); // how many bytes per chunk
    $buffer = '';
    $cnt = 0;
    $handle = fopen($filename, 'rb');
    if ($handle === false) {
        return false;
    }
    while (!feof($handle)) {
        $buffer = fread($handle, $chunksize);
        echo $buffer;
        flush();
        if ($retbytes) {
            $cnt += strlen($buffer);
        }
    }
    $status = fclose($handle);
    if ($retbytes && $status) {
        return $cnt; // return num. bytes delivered like readfile() does.
    }
    return $status;
}

if (!preg_match('/^[0-9]+-[0-9]+$/', $_GET['db'])) {
    die;
}

$filename = ConfigHelper::getConfig('directories.backup_dir') . DIRECTORY_SEPARATOR . 'lms-' . $_GET['db'] . '.sql';
$suffix = '';

header('Content-Type: application/octet-stream');
[$db_dump_date, $db_schema_date] = explode('-', $_GET['db']);
if (extension_loaded('zlib') && strstr($_GET['file'], 'sql.gz')) {
    $suffix = '.gz';
    $filename .= '.gz';
}
header('Content-Disposition: attachment; filename=lms-backup-' . date('Ymd-His', intval($db_dump_date)) . '-' . intval($db_schema_date) . '.sql' . $suffix);
header('Pragma: public');
header('Content-Length: ' . filesize($filename));
set_time_limit(0);
readfile_chunked($filename, false);

return true;
