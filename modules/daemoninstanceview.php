<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetOptionList($instanceid)
{
    global $DB;
    $list = $DB->GetAll('SELECT id, var, value, description, disabled
		FROM daemonconfig
		WHERE instanceid = ?
		ORDER BY var', array($instanceid));
    return $list;
}

$instance = $DB->GetRow(
    'SELECT i.id, hosts.id AS hostid, i.name, hosts.name AS hostname
	FROM daemoninstances i, hosts
	WHERE hosts.id = i.hostid AND i.id = ?',
    array($_GET['id'])
);

$layout['pagetitle'] = trans(
    'Configuration of Instance: $a/$b',
    $instance['name'],
    '<A href="?m=daemoninstancelist&id=' . $instance['hostid'] . '">' . $instance['hostname'] . '</A>'
);

$optionlist = GetOptionList($instance['id']);

$SESSION->add_history_entry();

$SMARTY->assign('optionlist', $optionlist);
$SMARTY->assign('instance', $instance);
$SMARTY->display('daemon/daemoninstanceview.html');
