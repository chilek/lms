<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetHostIdByName($name)
{
    global $DB;
    return $DB->GetOne('SELECT id FROM hosts WHERE name = ?', array($name));
}

$hostadd = $_POST['hostadd'] ?? null;

if ($hostadd) {
    $hostadd['name'] = trim($hostadd['name']);
    $hostadd['description'] = trim($hostadd['description']);

    if ($hostadd['name']=='' && $hostadd['description']=='') {
        $SESSION->redirect('?m=hostlist');
    }

    if ($hostadd['name'] == '') {
        $error['name'] = trans('Host name is required!');
    } elseif (GetHostIdByName($hostadd['name'])) {
        $error['name'] = trans('Host with specified name exists!');
    }

    if (!$error) {
        $args = array(
            'name' => $hostadd['name'],
            'description' => $hostadd['description']
        );
        $DB->Execute('INSERT INTO hosts (name, description) VALUES (?,?)', array_values($args));

        if ($SYSLOG) {
            $args[SYSLOG::RES_HOST] = $DB->GetLastInsertID('hosts');
            $SYSLOG->AddMessage(SYSLOG::RES_HOST, SYSLOG::OPER_ADD, $args);
        }

        if (!isset($hostadd['reuse'])) {
            $SESSION->redirect('?m=hostlist');
        }

        unset($hostadd['name']);
        unset($hostadd['description']);
    }
}

$layout['pagetitle'] = trans('New Host');

$SESSION->add_history_entry();

$SMARTY->assign('error', $error);
$SMARTY->assign('hostadd', $hostadd);
$SMARTY->display('host/hostadd.html');
