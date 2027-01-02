<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$state = $DB->GetRow('SELECT * FROM states WHERE id = ?', array($_GET['id']));

$name = $state['name'];

$stateedit = $_POST['stateedit'] ?? null;

if (!empty($stateedit)) {
    $stateedit['name'] = trim($stateedit['name']);
    $stateedit['description'] = trim($stateedit['description']);
    $stateedit['id'] = $state['id'];

    if ($stateedit['name'] == '') {
        $error['name'] = trans('State name is required!');
    }

    if (!$error) {
        $args = array(
            'name' => $stateedit['name'],
            'description' => $stateedit['description'],
            SYSLOG::RES_STATE => $stateedit['id']
        );
        $DB->Execute('UPDATE states SET name=?, description=? WHERE id=?', array_values($args));

        if ($SYSLOG) {
            $SYSLOG->AddMessage(SYSLOG::RES_STATE, SYSLOG::OPER_UPDATE, $args);
        }

        $SESSION->redirect('?m=statelist');
    }

    $state = $stateedit;
}

$layout['pagetitle'] = trans('State Edit: $a', htmlspecialchars($name));

$SESSION->add_history_entry();

$SMARTY->assign('stateedit', $state);
$SMARTY->assign('error', $error);
$SMARTY->display('state/stateedit.html');
