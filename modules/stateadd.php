<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$stateadd = $_POST['stateadd'] ?? null;

if (!empty($stateadd)) {
    $stateadd['name'] = trim($stateadd['name']);

    if ($stateadd['name']=='' && $stateadd['description']=='') {
        $SESSION->redirect('?m=statelist');
    }

    if ($stateadd['name'] == '') {
        $error['name'] = trans('State name is required!');
    }

    if (!$error) {
        $args = array(
            'name' => $stateadd['name'],
            'description' => $stateadd['description']
        );
        $DB->Execute('INSERT INTO states (name, description)
				VALUES (?,?)', array_values($args));

        if ($SYSLOG) {
            $args[SYSLOG::RES_STATE] = $DB->GetLastInsertID('states');
            $SYSLOG->AddMessage(SYSLOG::RES_STATE, SYSLOG::OPER_ADD, $args);
        }

        if (!isset($stateadd['reuse'])) {
            $SESSION->redirect('?m=statelist');
        }

        unset($stateadd['name']);
        unset($stateadd['description']);
    }
}

$layout['pagetitle'] = trans('New State');

$SESSION->add_history_entry();

$SMARTY->assign('stateadd', $stateadd);
$SMARTY->assign('error', $error);
$SMARTY->display('state/stateadd.html');
