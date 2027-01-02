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

$id = intval($_GET['id']);

$host = $DB->GetRow('SELECT id, name, description FROM hosts WHERE id=?', array($id));

$layout['pagetitle'] = trans('Host Edit: $a', htmlspecialchars($host['name']));

if (isset($_POST['hostedit'])) {
    $hostedit = $_POST['hostedit'];
    $hostedit['name'] = trim($hostedit['name']);
    $hostedit['description'] = trim($hostedit['description']);

    if ($hostedit['name'] == '') {
        $error['name'] = trans('Host name is required!');
    } elseif ($host['name']!=$hostedit['name']) {
        if (GetHostIdByName($hostedit['name'])) {
            $error['name'] = trans('Host with specified name exists!');
        }
    }

    if (!$error) {
        $args = array(
            'name' => $hostedit['name'],
            'description' => $hostedit['description'],
            SYSLOG::RES_HOST => $id
        );
        $DB->Execute('UPDATE hosts SET name=?, description=? WHERE id=?', array_values($args));

        if ($SYSLOG) {
            $SYSLOG->AddMessage(SYSLOG::RES_HOST, SYSLOG::OPER_UPDATE, $args);
        }

        $SESSION->redirect('?m=hostlist');
    }

    $host['name'] = $hostedit['name'];
    $host['description'] = $hostedit['description'];
}

$SESSION->add_history_entry();

$SMARTY->assign('hostedit', $host);
$SMARTY->assign('error', $error);
$SMARTY->display('host/hostedit.html');
