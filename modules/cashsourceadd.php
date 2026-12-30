<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$sourceadd = $_POST['sourceadd'] ?? null;

if ($sourceadd) {
    $sourceadd['name'] = trim($sourceadd['name']);
    $sourceadd['description'] = trim($sourceadd['description']);

    if ($sourceadd['name']=='' && $sourceadd['description']=='') {
        $SESSION->redirect('?m=cashsourcelist');
    }

    if ($sourceadd['name'] == '') {
        $error['name'] = trans('Source name is required!');
    } elseif (mb_strlen($sourceadd['name'])>32) {
        $error['name'] = trans('Source name is too long!');
    } elseif ($DB->GetOne('SELECT 1 FROM cashsources WHERE name = ?', array($sourceadd['name']))) {
        $error['name'] = trans('Source with specified name exists!');
    }

    if ($sourceadd['account'] != '' && (strlen($sourceadd['account'])>48 || !preg_match('/^([A-Z][A-Z])?[0-9]+$/', $sourceadd['account']))) {
        $error['account'] = trans('Wrong account number!');
    }

    if (isset($sourceadd['isdefault']) && $DB->GetOne('SELECT id FROM cashsources WHERE isdefault = ?', array(1))) {
        $error['isdefault'] = trans('Only one cash import source can be set as default!');
    }

    if (!$error) {
        $args = array(
            'name' => $sourceadd['name'],
            'description' => $sourceadd['description'],
            'account' => $sourceadd['account'],
            'isdefault' => isset($sourceadd['isdefault']) ? 1 : 0,
        );
        $DB->Execute('INSERT INTO cashsources (name, description, account, isdefault) VALUES (?, ?, ?, ?)', array_values($args));

        if ($SYSLOG) {
            $args[SYSLOG::RES_CASHSOURCE] = $DB->GetLastInsertID('cashsources');
            $SYSLOG->AddMessage(SYSLOG::RES_CASHSOURCE, SYSLOG::OPER_ADD, $args);
        }

        if (!isset($sourceadd['reuse'])) {
            $SESSION->redirect('?m=cashsourcelist');
        }

        unset($sourceadd['name']);
        unset($sourceadd['description']);
    }
}

$layout['pagetitle'] = trans('Cash Import Source New');

$SESSION->add_history_entry();

$SMARTY->assign('error', $error);
$SMARTY->assign('sourceadd', $sourceadd);
$SMARTY->display('cash/cashsourceadd.html');
