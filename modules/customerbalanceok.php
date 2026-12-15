<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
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
