<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetInstanceList($hostid)
{
    global $DB;

    $where = $hostid ? 'WHERE hostid = ' . intval($hostid) : '';

    return $DB->GetAll('SELECT daemoninstances.id AS id, daemoninstances.name AS name, daemoninstances.description AS description, 
			module, crontab, priority, disabled, hosts.name AS hostname
			FROM daemoninstances LEFT JOIN hosts ON hosts.id = hostid '
            . $where .
            ' ORDER BY hostname, priority, name');
}

$layout['pagetitle'] = trans('Instances List');

if (!isset($_GET['id'])) {
        $SESSION->restore('dilh', $hostid);
} else {
    $hostid = intval($_GET['id']);
}
$SESSION->save('dilh', $hostid);

$instancelist = GetInstanceList($hostid);

$SESSION->add_history_entry();

$SMARTY->assign('instancelist', $instancelist);
$SMARTY->assign('hostid', $hostid);
$SMARTY->assign('hosts', $DB->GetAll('SELECT id, name FROM hosts ORDER BY name'));
$SMARTY->display('daemon/daemoninstancelist.html');
