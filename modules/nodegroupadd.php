<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['nodegroupadd'])) {
    $nodegroupadd = $_POST['nodegroupadd'];

    foreach ($nodegroupadd as $key => $value) {
        $nodegroupadd[$key] = trim($value);
    }

    if ($nodegroupadd['name']=='' && $nodegroupadd['description']=='') {
        $SESSION->redirect('?m=nodegrouplist');
    }

    if ($nodegroupadd['name'] == '') {
        $error['name'] = trans('Group name required!');
    } elseif (mb_strlen($nodegroupadd['name']) > 255) {
        $error['name'] = trans('Group name is too long!');
    } elseif (!preg_match('/^[\._\-0-9\pL]+$/u', $nodegroupadd['name'])) {
        $error['name'] = trans('Invalid chars in group name!');
    } elseif ($DB->GetOne('SELECT 1 FROM nodegroups WHERE name = ?', array($nodegroupadd['name']))) {
        $error['name'] = trans('Group with name $a already exists!', $nodegroupadd['name']);
    }

    if (!$error) {
        $prio = $DB->GetOne('SELECT MAX(prio)+1 FROM nodegroups');
        $args = array(
            'name' => $nodegroupadd['name'],
            'description' => $nodegroupadd['description'],
            'prio' => ($prio != null ? $prio : 1)
        );
        $inserted = $DB->Execute('INSERT INTO nodegroups (name, description, prio)
				VALUES (?, ?, ?)', array_values($args));
        if (!$inserted) {
            $error['name'] = trans('Operation failed!');
        } else {
            $id = $DB->GetLastInsertID('nodegroups');
            if ($SYSLOG) {
                $args[SYSLOG::RES_NODEGROUP] = $id;
                $SYSLOG->AddMessage(SYSLOG::RES_NODEGROUP, SYSLOG::OPER_ADD, $args);
            }

            if (isset($nodegroupadd['reuse'])) {
                $nodegroupadd = array('reuse' => 1);
            } else {
                $SESSION->redirect('?m=nodegrouplist&id=' . $id);
            }
        }
    }

    $SMARTY->assign('error', $error);
    $SMARTY->assign('nodegroupadd', $nodegroupadd);
}

$layout['pagetitle'] = trans('New Group');

$SMARTY->display('node/nodegroupadd.html');
