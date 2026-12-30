<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['registry'])) {
    $registry = $_POST['registry'];

    if ($registry['name'] == '') {
        $error['name'] = trans('Registry name must be defined!');
    }

    if ($registry['name'] != '' && $DB->GetOne('SELECT id FROM cashregs WHERE name=?', array($registry['name']))) {
        $error['name'] = trans('Registry with specified name already exists!');
    }

    if (isset($registry['users'])) {
        foreach ($registry['users'] as $key => $value) {
            $registry['rights'][] = array('id' => $key, 'rights' => array_sum($value), 'name' => $registry['usernames'][$key]);
        }
    }

    if (!$error) {
        $args = array(
            'name' => $registry['name'],
            'description' => $registry['description'],
            'in_' . SYSLOG::getResourceKey(SYSLOG::RES_NUMPLAN) => empty($registry['in_numberplanid']) ? null : $registry['in_numberplanid'],
            'out_' . SYSLOG::getResourceKey(SYSLOG::RES_NUMPLAN) => empty($registry['out_numberplanid']) ? null : $registry['out_numberplanid'],
            'disabled' => empty($registry['disabled']) ? 0 : 1,
            'balanceexclude' => empty($registry['balanceexclude']) ? 0 : 1,
            'cashsourceid' => empty($registry['cashsourceid']) || !intval($registry['cashsourceid']) ? null : intval($registry['cashsourceid']),
            'receiptdatesource' => empty($registry['receiptdatesource']) || !intval($registry['receiptdatesource']) ? null : intval($registry['receiptdatesource']),
        );
        $DB->Execute(
            'INSERT INTO cashregs
            (name, description, in_numberplanid, out_numberplanid, disabled, balanceexclude, cashsourceid, receiptdatesource)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            $args
        );

        $id = $DB->GetOne('SELECT id FROM cashregs WHERE name=?', array($registry['name']));

        if ($SYSLOG) {
            $args[SYSLOG::RES_CASHREG] = $id;
            $SYSLOG->AddMessage(
                SYSLOG::RES_CASHREG,
                SYSLOG::OPER_ADD,
                $args,
                array('in_' . SYSLOG::getResourceKey(SYSLOG::RES_NUMPLAN),
                    'out_' . SYSLOG::getResourceKey(SYSLOG::RES_NUMPLAN))
            );
        }

        if (isset($registry['rights'])) {
            foreach ($registry['rights'] as $right) {
                if ($right['rights']) {
                    $args = array(
                    SYSLOG::RES_CASHREG => $id,
                    SYSLOG::RES_USER => $right['id'],
                    'rights' => $right['rights'],
                    );
                    $DB->Execute('INSERT INTO cashrights (regid, userid, rights) VALUES(?, ?, ?)', array_values($args));
                    if ($SYSLOG) {
                        $args[SYSLOG::RES_CASHRIGHT] = $DB->GetLastInsertID('cashrights');
                        $SYSLOG->AddMessage(SYSLOG::RES_CASHRIGHT, SYSLOG::OPER_ADD, $args);
                    }
                }
            }
        }

        $SESSION->redirect('?m=cashreginfo&id=' . $id);
    }
}

$users = $LMS->GetUserNames();

foreach ($users as $user) {
    $user['rights'] = $registry['users'][$user['id']] ?? 0;
    $registry['nrights'][] = $user;
}
$registry['rights'] = $registry['nrights'];

$layout['pagetitle'] = trans('New Cash Registry');

$SESSION->add_history_entry();

$SMARTY->assign('registry', $registry);
$SMARTY->assign('numberplanlist', $LMS->GetNumberPlans(array(
    'doctype' => DOC_RECEIPT,
)));
$SMARTY->assign('sourcelist', $LMS->getCashSources());
$SMARTY->assign('error', $error);
$SMARTY->display('cash/cashregadd.html');
