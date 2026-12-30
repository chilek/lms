<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$regid = intval($_GET['regid'] ?? 0);

if (!$regid) {
        $SESSION->redirect('?m=cashreglist');
}

if ($DB->GetOne('SELECT rights FROM cashrights WHERE userid=? AND regid=?', array(Auth::GetCurrentUser(), $regid))<2) {
        $SMARTY->display('noaccess.html');
        $SESSION->close();
        die;
}

if (isset($_POST['reglog'])) {
    $reglog = $_POST['reglog'];

    foreach ($reglog as $key => $value) {
            $reglog[$key] = trim($value);
    }

    if ($reglog['value']=='' && $reglog['description']=='' && $reglog['time']=='') {
        $SESSION->redirect('?m=cashreglogview&regid=' . $regid);
    }

    $reglog['value'] = str_replace(',', '.', $reglog['value']);

    if ($reglog['value'] == '') {
        $error['value'] = trans('Cash state value is required!');
    } elseif (!preg_match('/^[-]?[0-9.,]+$/', $reglog['value'])) {
            $error['value'] = trans('Incorrect value!');
    }

    if (!empty($reglog['time'])) {
        $time = datetime_to_timestamp($reglog['time']);
        if (empty($time)) {
            $error['time'] = trans('Wrong datetime format!');
        }
    } else {
        $time = time();
    }

    if (!$error) {
        $snapshot = $DB->GetOne(
            'SELECT SUM(value) FROM receiptcontents
			LEFT JOIN documents ON (docid = documents.id)
			WHERE cdate <= ? AND regid = ?',
            array($time, $regid)
        );

        $args = array(
            'time' => $time,
            'description' => $reglog['description'],
            'value' => $reglog['value'],
            SYSLOG::RES_CASHREG => $regid,
            SYSLOG::RES_USER => Auth::GetCurrentUser(),
            'snapshot' => str_replace(',', '.', floatval($snapshot))
        );
        $DB->Execute('INSERT INTO cashreglog (time, description, value, regid, userid, snapshot)
				VALUES(?, ?, ?, ?, ?, ?)', array_values($args));
        if ($SYSLOG) {
            $args[SYSLOG::RES_CASHREGHIST] = $DB->GetLastInsertID('cashreglog');
            $SYSLOG->AddMessage(SYSLOG::RES_CASHREGHIST, SYSLOG::OPER_ADD, $args);
        }

        $SESSION->redirect('?m=cashreglogview&regid=' . $regid);
    }
}

$reglog['regid'] = $regid;

$layout['pagetitle'] = trans('New Cash History Entry');

$SESSION->add_history_entry();

$SMARTY->assign('reglog', $reglog);
$SMARTY->assign('error', $error);
$SMARTY->display('cash/cashreglogadd.html');
