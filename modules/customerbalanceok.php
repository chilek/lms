<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$customerid = $_GET['id'];

if ($LMS->CustomerExists($customerid) && $LMS->checkUserCustomerPermission($customerid)) {
    if ($DB->BeginTrans() === false) {
        $SESSION->redirect_to_history_entry();
        return;
    }
    if (!$DB->GetOne('SELECT id FROM customers WHERE id = ? FOR UPDATE', array($customerid))) {
        $DB->RollbackTrans();
        $SESSION->redirect_to_history_entry();
        return;
    }
    $balance = $LMS->GetCustomerBalance($customerid);

    if ($balance < 0) {
        $inserted = $DB->Execute(
            'INSERT INTO cash (time, type, userid, value, currency, customerid, comment)
			VALUES (?NOW?, 1, ?, ?, ?, ?, ?)',
            array(Auth::GetCurrentUser(),
                str_replace(',', '.', $balance*-1),
                Localisation::getCurrentCurrency(),
                $customerid,
                trans('Accounted'))
        );
        // A debt can exist without any open invoice. Zero documents is a valid result.
        if ($inserted !== 1 || $DB->Execute(
            'UPDATE documents SET closed = 1
			WHERE customerid = ? AND type IN (?, ?) AND closed = 0',
            array($customerid, DOC_INVOICE, DOC_CNOTE)
        ) === false) {
            $DB->RollbackTrans();
            $SESSION->redirect_to_history_entry();
            return;
        }
    }
    $DB->CommitTrans();
}

$SESSION->redirect_to_history_entry();
