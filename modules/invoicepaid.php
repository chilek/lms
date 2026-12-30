<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$SESSION->restore('ilm', $marks);
$SESSION->remove('ilm');
$ids = Utils::filterIntegers(array_replace((array) $marks, (array) ($_POST['marks'] ?? array())));

foreach (array_unique($ids) as $invoiceid) {
    if ($DB->BeginTrans() === false) {
        continue;
    }
    $document = $DB->GetRow(
        'SELECT customerid, closed, type, reference, currency, currencyvalue FROM documents
        WHERE id = ? AND type IN ? AND cancelled = 0
            AND divisionid IN (SELECT divisionid FROM userdivisions WHERE userid = ?)
            AND (customerid IS NULL OR customerid IN (SELECT id FROM customerview))
        FOR UPDATE',
        array($invoiceid, array(DOC_INVOICE, DOC_CNOTE, DOC_INVOICE_PRO), Auth::GetCurrentUser())
    );
    if (!$document) {
        $DB->RollbackTrans();
        continue;
    }

    if (!$document['closed'] && $document['customerid']
        && ConfigHelper::checkConfig('phpui.invoice_check_payment')) {
        // Credit notes store the corrected line, and the balance entry is the
        // per-line difference. Summing both whole documents charges lines that
        // the note does not contain and blocks settlement when the reference
        // cannot be loaded.
        if ($document['type'] == DOC_CNOTE) {
            $value = $DB->GetOne(
                'SELECT SUM(diff_grossvalue) FROM vinvoicecontents WHERE docid = ?',
                array($invoiceid)
            );
        } else {
            $value = $DB->GetOne('SELECT SUM(grossvalue) FROM vinvoicecontents WHERE docid = ?', array($invoiceid));
        }
        if ($value === false) {
            $DB->RollbackTrans();
            continue;
        }
        if ($value === null) {
            $value = 0;
        }
        if ($document['currencyvalue'] <= 0 || empty($document['currency'])) {
            $DB->RollbackTrans();
            continue;
        }
        if ($value != 0) {
            if (!$LMS->AddBalance(array(
                'type' => 1,
                'time' => time(),
                'value' => $value,
                'currency' => $document['currency'],
                'currencyvalue' => $document['currencyvalue'],
                'customerid' => $document['customerid'],
                'comment' => trans('Accounted'),
            ))) {
                $DB->RollbackTrans();
                continue;
            }
        }
    }

    $closed = intval(!$document['closed']);
    if ($DB->Execute(
        'UPDATE documents SET closed = ? WHERE id = ?',
        array($closed, $invoiceid)
    ) !== 1) {
        $DB->RollbackTrans();
        continue;
    }
    if ($SYSLOG) {
        $args = array(
            SYSLOG::RES_DOC => $invoiceid,
            SYSLOG::RES_CUST => $document['customerid'],
            'closed' => $closed,
        );
        $SYSLOG->AddMessage(SYSLOG::RES_DOC, SYSLOG::OPER_UPDATE, $args);
    }
    $DB->CommitTrans();
}

$SESSION->redirect_to_history_entry();
