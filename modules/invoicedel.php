<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$ids = $_POST['marks'] ?? array($_GET['id']);
$ids = Utils::filterIntegers($ids);
if (empty($ids)) {
    return;
}

foreach ($ids as $id) {
    if ($LMS->isDocumentPublished($id) && !ConfigHelper::checkPrivilege('published_document_modification')) {
        continue;
    }

    if ($LMS->getDocumentType($id) != DOC_INVOICE_PRO && $LMS->isDocumentReferenced($id)) {
        continue;
    }

    if ($LMS->isArchiveDocument($id)) {
        continue;
    }

    if ($LMS->isKsefDocument($id)) {
        continue;
    }

    if (!$LMS->checkUserDocumentPermission($id)) {
        continue;
    }

    $hook_data = $LMS->executeHook('invoicedel_before_delete', array(
        'id' => $id,
    ));
    if (isset($hook_data['continue']) && empty($hook_data['continue'])) {
        continue;
    }

    if (isset($_GET['documents'])) {
        $refdocs = $LMS->getDocumentReferences($id);
    } else {
        $refdocs = null;
    }

    $errorCount = $DB->GetErrorCount();
    if ($DB->BeginTrans() === false) {
        die(trans('Database errors occurred!'));
    }

    $LMS->InvoiceDelete($id);
    if (!empty($refdocs)) {
        foreach ($refdocs as $refdoc) {
            $LMS->DeleteDocument($refdoc['docid'], [], false);
        }
    }

    if (!$LMS->commitAttachmentChanges($errorCount)) {
        die(trans('Database errors occurred!'));
    }
}

$SESSION->redirect($_SERVER['HTTP_REFERER']);
