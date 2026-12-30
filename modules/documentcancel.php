<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if ($LMS->getDocumentType($id) >= 0 || !$LMS->isDocumentAccessible($id)) {
        access_denied();
    }

    if (isset($_GET['recover'])) {
        if (!$DB->Execute(
            'UPDATE documents SET cancelled = 0 WHERE id = ? AND cancelled = 1',
            array($id)
        )) {
            return;
        }
        $document = $DB->GetRow('SELECT * FROM documents WHERE id = ?', array($id));
    } else {
        if ($LMS->isDocumentPublished($id) && !ConfigHelper::checkPrivilege('published_document_modification')) {
            return;
        }

        if ($LMS->isDocumentReferenced($id)) {
            return;
        }

        if ($LMS->isArchiveDocument($id)) {
            return;
        }

        $hook_data = $LMS->executeHook('documentcancel_before_cancel', array(
            'id' => $id,
        ));
        if (isset($hook_data['continue']) && empty($hook_data['continue'])) {
            return;
        }

        if (!$DB->Execute(
            'UPDATE documents SET cancelled = 1 WHERE id = ? AND cancelled = 0',
            array($id)
        )) {
            return;
        }
        $document = $DB->GetRow('SELECT * FROM documents WHERE id = ?', array($id));
    }

    if ($SYSLOG) {
        $args = array(
            SYSLOG::RES_DOC => $document['id'],
            SYSLOG::RES_CUST => $document['customerid'],
            SYSLOG::RES_USER => Auth::GetCurrentUser()
        );
        $SYSLOG->AddMessage(SYSLOG::RES_DOC, SYSLOG::OPER_UPDATE, $args);
    }

    $SESSION->redirect_to_history_entry();
}

$SESSION->redirect('?m=documentlist');
