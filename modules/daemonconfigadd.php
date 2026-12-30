<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$config = $_POST['config'] ?? null;

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
}

if ($config) {
    foreach ($config as $idx => $key) {
        $config[$idx] = trim($key);
    }

    $config['instanceid'] = $id;

    if ($config['var']=='' && $config['description']=='' && $config['value']=='') {
        $SESSION->redirect('?m=daemoninstanceview&id=' . $config['instanceid']);
    }

    if ($config['var'] == '') {
        $error['var'] = trans('Option name is required!');
    } elseif ($DB->GetOne('SELECT id FROM daemonconfig WHERE var=? AND instanceid=?', array($config['var'], $config['instanceid']))) {
        $error['var'] = trans('Option with specified name exists in that instance!');
    }

    if (!$error) {
        $config['value'] = str_replace("\r\n", "\n", $config['value']);

        $args = array(
            'var' => $config['var'],
            SYSLOG::RES_DAEMONINST => $config['instanceid'],
            'description' => $config['description'],
            'value' => $config['value']
        );
        $DB->Execute('INSERT INTO daemonconfig (var, instanceid, description, value) VALUES (?,?,?,?)', array_values($args));

        if ($SYSLOG) {
            $hostid = $DB->GetOne('SELECT hostid FROM daemoninstances WHERE id = ?', array($config['instanceid']));
            $args[SYSLOG::RES_DAEMONCONF] = $DB->GetLastInsertID('daemonconfig');
            $args[SYSLOG::RES_HOST] = $hostid;
            $SYSLOG->AddMessage(SYSLOG::RES_DAEMONCONF, SYSLOG::OPER_ADD, $args);
        }

        if (!isset($config['reuse'])) {
            $SESSION->redirect('?m=daemoninstanceview&id=' . $config['instanceid']);
        }

        unset($config['var']);
        unset($config['value']);
        unset($config['description']);
    }
}

$instance = $DB->GetRow('SELECT daemoninstances.name AS name, hosts.name AS hostname FROM daemoninstances, hosts WHERE hosts.id=hostid AND daemoninstances.id=?', array($id));

$layout['pagetitle'] = trans('New Option for Instance: $a/$b', $instance['name'], $instance['hostname']);

$SESSION->add_history_entry();

$SMARTY->assign('error', $error);
$SMARTY->assign('instanceid', $id);
$SMARTY->assign('config', $config);
$SMARTY->display('daemon/daemonconfigadd.html');
