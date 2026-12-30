<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$fileType = null;
if (empty($_GET['fileType'])) {
    die();
} else {
    $fileType = $_GET['fileType'];
}

$lms = LMS::getInstance();

function write_ini_file($configs_arr)
{
    $content = "";
    foreach ($configs_arr as $key => $elem) {
        $content .= "[" . $key . "]\n";
        foreach ($elem as $key2 => $elem2) {
            if (is_array($elem2)) {
                for ($i = 0; $i < count($elem2); $i++) {
                    $content .= $key2 . "[] = \"" . str_replace('"', '\"', $elem2[$i]) . "\"\n";
                }
            } else if ($elem2 == "") {
                $content .= $key2 . " = \n";
            } else {
                $content .= $key2 . " = \"" . str_replace('"', '\"', $elem2) . "\"\n";
            }
        }
    }
    print $content;
}

function write_sql_file($configs_arr)
{
    $content = "-- LMS configuration export (standard SQL literals; MySQL: NO_BACKSLASH_ESCAPES)" . PHP_EOL;
    foreach ($configs_arr as $key => $elem) {
        unset($elem['id'], $elem['userid'], $elem['configid'], $elem['divisionid']);
        $content .= "INSERT INTO uiconfig (section, var, value, description, disabled, type)";
        $content .= " VALUES ("
            . "'" . str_replace("'", "''", (string) $elem['section']) . "',"
            . "'" . str_replace("'", "''", (string) $elem['var']) . "',"
            . "'" . str_replace("'", "''", (string) $elem['value']) . "',"
            . "'" . str_replace("'", "''", (string) $elem['description']) . "',"
            . intval($elem['disabled']) . ","
            . intval($elem['type']) . ");". PHP_EOL;
    }
    print $content;
}

if (isset($_POST['marks'])) {
    $options = Utils::filterIntegers($_POST['marks']);
    if (!empty($options)) {
        $configs = array();
        foreach ($options as $idx => $option) {
            $variable = $lms->GetConfigVariable($idx);
            if ($fileType == 'ini') {
                $configs[$variable['section']][$variable['var']] = $variable['value'];
            } else {
                $configs[] = $variable;
            }
        }
    }
}

if (!empty($configs)) {
    $cdate = date('YmdHi', time());
    $filename = 'configexport';

    if ($fileType == 'ini') {
        if (count($configs) == 1) {
            reset($configs);
            $section = key($configs);
            $filename .= '-' . $section;
        }
    } else {
        $section = array_unique(array_column($configs, 'section'));
        $distinctSections = count($section);
        if (count($section) == 1) {
            $filename .= '-' . $section[0];
        }
    }
    if (!isset($_GET['source-division']) && !isset($_GET['source-user'])) {
        $filename .= '-' . trans('global value');
    }
    if (isset($_GET['source-division']) && !isset($_GET['source-user'])) {
        $filename .= '-' . $_GET['source-division'];
    }
    if (isset($_GET['source-division']) && isset($_GET['source-user'])) {
        $filename .= '-' . $_GET['source-division'] . '-' . $_GET['source-user'];
    }
    if (!isset($_GET['source-division']) && isset($_GET['source-user'])) {
        $filename .= '-' . $_GET['source-user'];
    }
    $filename .= '-' . $cdate;

    $filename = clear_utf($filename);
    $fileExtension = ($fileType == 'ini' ? '.ini' : '.sql');
    $filename = str_replace(' ', '', $filename) . $fileExtension;

    // wysyłamy ...
    header('Content-Type: text/plain');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: public');

    if ($fileType == 'ini') {
        write_ini_file($configs);
    } else {
        write_sql_file($configs);
    }
}
