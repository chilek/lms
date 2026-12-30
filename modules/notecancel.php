<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    $DB->BeginTrans();
    $document = $DB->GetRow(
        'SELECT id, customerid, cancelled FROM documents
        WHERE id = ? AND type IN ?
            AND divisionid IN (SELECT divisionid FROM userdivisions WHERE userid = ?)
            AND (customerid IS NULL OR customerid IN (SELECT id FROM customerview))
        FOR UPDATE',
        array($id, array(DOC_DNOTE), Auth::GetCurrentUser())
    );
    if (!$document) {
        $DB->RollbackTrans();
        access_denied();
    }
    if (isset($_GET['recover'])) {
        if (!$document['cancelled'] || !$DB->Execute('UPDATE documents SET cancelled = 0 WHERE id = ?', array($id))) {
            $DB->RollbackTrans();
            $SESSION->redirect('?m=notelist');
        }

        $note = $LMS->GetNoteContent($id);
        if (empty($note['content'])) {
            $DB->RollbackTrans();
            $SESSION->redirect('?m=notelist');
        }

        foreach ($note['content'] as $idx => $content) {
            if (!$LMS->AddBalance(array(
                'time' => $note['cdate'],
                'value' => $content['value'] * -1,
                'currency' => $note['currency'],
                'currencyvalue' => $note['currencyvalue'],
                'customerid' => $note['customerid'],
                'comment' => $content['description'],
                'docid' => $id,
                'itemid' => $content['itemid'],
            ))) {
                $DB->RollbackTrans();
                $SESSION->redirect('?m=notelist');
            }
        }
        if ($SYSLOG) {
            $args = array(
                SYSLOG::RES_DOC => $note['id'],
                SYSLOG::RES_CUST => $note['customerid'],
                SYSLOG::RES_USER => Auth::GetCurrentUser()
            );
            $SYSLOG->AddMessage(SYSLOG::RES_DOC, SYSLOG::OPER_UPDATE, $args);
        }
    } else {
        if ($LMS->isDocumentPublished($id) && !ConfigHelper::checkPrivilege('published_document_modification')) {
            $DB->RollbackTrans();
            return;
        }

        if ($LMS->isArchiveDocument($id)) {
            $DB->RollbackTrans();
            return;
        }

        if ($document['cancelled'] || !$DB->Execute('UPDATE documents SET cancelled = 1 WHERE id = ?', array($id))
            || $DB->Execute('DELETE FROM cash WHERE docid = ?', array($id)) === false) {
            $DB->RollbackTrans();
            $SESSION->redirect('?m=notelist');
        }
        if ($SYSLOG) {
            $args = array(
                SYSLOG::RES_DOC => $document['id'],
                SYSLOG::RES_CUST => $document['customerid'],
                SYSLOG::RES_USER => Auth::GetCurrentUser()
            );
            $SYSLOG->AddMessage(SYSLOG::RES_DOC, SYSLOG::OPER_UPDATE, $args);
        }
    }
    $DB->CommitTrans();
}

$SESSION->redirect('?m=notelist');
