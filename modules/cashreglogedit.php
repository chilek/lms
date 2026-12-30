<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$reglog = $DB->GetRow('SELECT * FROM cashreglog WHERE id = ?', array(intval($_GET['id'])));

if (!$reglog) {
    $SESSION->redirect('?m=cashreglist');
}
$regid = $reglog['regid'];
$reglog['time'] = date('Y/m/d H:i', $reglog['time']);

if ($DB->GetOne('SELECT rights FROM cashrights WHERE userid=? AND regid=?', array(Auth::GetCurrentUser(), $regid))<256) {
        $SMARTY->display('noaccess.html');
        $SESSION->close();
        die;
}

if (isset($_POST['reglog'])) {
    $reglog = $_POST['reglog'];

    foreach ($reglog as $key => $value) {
            $reglog[$key] = trim($value);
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
            SYSLOG::RES_USER => Auth::GetCurrentUser(),
            'snapshot' => str_replace(',', '.', floatval($snapshot)),
            SYSLOG::RES_CASHREGHIST => intval($_GET['id'])
        );
        $DB->Execute('UPDATE cashreglog SET time=?, description=?, value=?, userid=?, snapshot=?
				WHERE id=?', array_values($args));
        if ($SYSLOG) {
            $args[SYSLOG::RES_CASHREG] = $regid;
            $SYSLOG->AddMessage(SYSLOG::RES_CASHREGHIST, SYSLOG::OPER_UPDATE, $args);
        }

        $SESSION->redirect_to_history_entry();
    }
}

$layout['pagetitle'] = trans('Cash History Entry Edit');

$SMARTY->assign('reglog', $reglog);
$SMARTY->assign('error', $error);
$SMARTY->display('cash/cashreglogedit.html');
