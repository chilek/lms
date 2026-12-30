<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$config = $DB->GetRow('SELECT hostid, c.id, var, value, c.description, c.disabled, instanceid FROM daemonconfig c
			JOIN daemoninstances i ON i.id = c.instanceid WHERE c.id=?', array($id));

if (isset($_POST['config'])) {
    $configedit = $_POST['config'];

    foreach ($configedit as $idx => $key) {
        $configedit[$idx] = trim($key);
    }

    if ($configedit['var'] == '') {
        $error['var'] = trans('Option name is required!');
    } elseif ($config['var']!=$configedit['var']) {
        if ($DB->GetOne('SELECT id FROM daemonconfig WHERE var=? AND instanceid=?', array($configedit['var'], $config['instanceid']))) {
            $error['var'] = trans('Option with specified name exists in that instance!');
        }
    }

    if (!isset($configedit['disabled'])) {
        $configedit['disabled'] = 0;
    }

    if (!$error) {
        $configedit['value'] = str_replace("\r\n", "\n", $configedit['value']);

        $args = array(
            'var' => $configedit['var'],
            'description' => $configedit['description'],
            'value' => $configedit['value'],
            'disabled' => $configedit['disabled'],
            SYSLOG::RES_DAEMONCONF => $_GET['id']
        );
        $DB->Execute('UPDATE daemonconfig SET var=?, description=?, value=?, disabled=? WHERE id=?', array_values($args));

        if ($SYSLOG) {
            $args[SYSLOG::RES_DAEMONINST] = $config['instanceid'];
            $args[SYSLOG::RES_HOST] = $config['hostid'];
            $SYSLOG->AddMessage(SYSLOG::RES_DAEMONCONF, SYSLOG::OPER_UPDATE, $args);
        }

        $SESSION->redirect('?m=daemoninstanceview&id=' . $config['instanceid']);
    }
} elseif (isset($_GET['statuschange'])) {
    if ($SYSLOG) {
        $args = array(
            SYSLOG::RES_HOST => $config['hostid'],
            SYSLOG::RES_DAEMONINST => $config['instanceid'],
            SYSLOG::RES_DAEMONCONF => $config['id'],
            'disabled' => $config['disabled'] ? 0 : 1
        );
        $SYSLOG->AddMessage(SYSLOG::RES_DAEMONCONF, SYSLOG::OPER_UPDATE, $args);
    }

    if ($config['disabled']) {
        $DB->Execute('UPDATE daemonconfig SET disabled=0 WHERE id=?', array($config['id']));
    } else {
        $DB->Execute('UPDATE daemonconfig SET disabled=1 WHERE id=?', array($config['id']));
    }

    $SESSION->redirect('?m=daemoninstanceview&id=' . $config['instanceid']);
}

$instance = $DB->GetRow('SELECT daemoninstances.name AS name, hosts.name AS hostname FROM daemoninstances, hosts WHERE hosts.id=hostid AND daemoninstances.id=?', array($config['instanceid']));

$layout['pagetitle'] = trans('Option Edit: $a/$b/$c', $config['var'], $instance['name'], $instance['hostname']);

$SESSION->add_history_entry();

$SMARTY->assign('error', $error);
$SMARTY->assign('config', $config);
$SMARTY->display('daemon/daemonconfigedit.html');
