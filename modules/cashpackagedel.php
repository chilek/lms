<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$sourcefileid = intval($_GET['id']);

if ($DB->GetOne(
    'SELECT 1 FROM cashimport
    WHERE sourcefileid = ?
        AND customerid IS NOT NULL
        AND customerid NOT IN (SELECT id FROM customerview)
    LIMIT 1',
    array($sourcefileid)
) || $DB->GetOne(
    'SELECT 1 FROM cash c
    JOIN cashimport i ON i.id = c.importid
    WHERE i.sourcefileid = ?
        AND c.customerid IS NOT NULL
        AND c.customerid NOT IN (SELECT id FROM customerview)
    LIMIT 1',
    array($sourcefileid)
)) {
    access_denied();
}
$name = $DB->GetOne('SELECT name FROM sourcefiles WHERE id = ?', array($sourcefileid));

if (!$name) {
    $layout['pagetitle'] = trans('Removing package "$a"', $name);
    $body = '<p>' . trans('Specified ID is not proper or does not exist!') . '</p>';
    $body .= '<a href="?' . $SESSION->get_history_entry() . '">' . trans('Back') . '</a></p>';
    $SMARTY->assign('body', $body);
    $SMARTY->display('dialog.html');
} else {
    $DB->BeginTrans();

    if ($SYSLOG) {
        $imports = $DB->GetAll('SELECT id, customerid, sourceid FROM cashimport WHERE sourcefileid = ?', array($sourcefileid));

        if (!empty($imports)) {
            $importids = array();
            foreach ($imports as $import) {
                $args = array(
                    SYSLOG::RES_CASHIMPORT => $import['id'],
                    SYSLOG::RES_CUST => $import['customerid'],
                    SYSLOG::RES_CASHSOURCE => $import['sourceid'],
                    SYSLOG::RES_SOURCEFILE => $sourcefileid,
                );
                $SYSLOG->AddMessage(SYSLOG::RES_CASHIMPORT, SYSLOG::OPER_DELETE, $args, array_keys($args));
                $importids[] = $import['id'];
            }
            $cash = $DB->GetAll('SELECT id, customerid, docid FROM cash WHERE importid IN (' . implode(',', $importids) . ')');
            if (!empty($cash)) {
                foreach ($cash as $item) {
                    $args = array(
                    SYSLOG::RES_CASH => $item['id'],
                    SYSLOG::RES_CUST => $item['customerid'],
                    SYSLOG::RES_DOC => $item['docid'],
                    );
                    $SYSLOG->AddMessage(SYSLOG::RES_CASH, SYSLOG::OPER_DELETE, $args);
                }
            }
            $userid = $DB->GetOne('SELECT userid FROM sourcefiles WHERE id = ?', array($sourcefileid));
            $args = array(
                SYSLOG::RES_SOURCEFILE => $sourcefileid,
                SYSLOG::RES_USER => $userid,
            );
            $SYSLOG->AddMessage(SYSLOG::RES_SOURCEFILE, SYSLOG::OPER_DELETE, $args);

            $imports = $importids;
        }
    } else {
        $imports = $DB->GetCol(
            'SELECT id
            FROM cashimport
            WHERE sourcefileid = ?',
            [
                $sourcefileid,
            ]
        );
    }

    if (!empty($imports)) {
        $DB->Execute(
            'DELETE FROM documents
            WHERE type = ?
                AND id IN (
                    SELECT DISTINCT docid FROM cash WHERE importid IN ?
                )',
            [
                DOC_RECEIPT,
                $imports,
            ]
        );

        $DB->Execute(
            'DELETE FROM cash
            WHERE importid IN ?',
            [
                $imports,
            ]
        );
    }

    $DB->Execute('DELETE FROM cashimport WHERE sourcefileid = ?', array($sourcefileid));
    $DB->Execute('DELETE FROM sourcefiles WHERE id = ?', array($sourcefileid));

    $DB->CommitTrans();

    $SESSION->redirect('?m=cashimport');
}
