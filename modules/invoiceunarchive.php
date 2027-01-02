<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['id'])) {
    if (is_array($_GET['id'])) {
        $ids = $_GET['id'];
    } else {
        $ids = array($_GET['id']);
    }
    $ids = Utils::filterIntegers($ids);
} elseif (isset($_GET['marks']) && isset($_POST['marks'])) {
    if ($_GET['marks'] == 'invoice') {
        $marks = $_POST['marks'];
    } else {
        $marks = array();
        if (isset($_POST['marks']['invoice'])) {
            $marks = $_POST['marks']['invoice'];
        }
        if (isset($_POST['marks']['note'])) {
            $marks = array_merge($marks, $_POST['marks']['note']);
        }
    }

    $ids = Utils::filterIntegers($marks);
    if (!empty($ids) && (!isset($_GET['marks']) || $_GET['marks'] == 'cash')) {
        $ids = $LMS->GetDocumentsForBalanceRecords($ids, array(DOC_INVOICE, DOC_CNOTE, DOC_INVOICE_PRO, DOC_DNOTE));
    }
}

if (empty($ids)) {
    $SESSION->redirect($_SERVER['HTTP_REFERER']);
}

$errorCount = $DB->GetErrorCount();
if ($DB->BeginTrans() !== false) {
    foreach ($ids as $id) {
        $LMS->DeleteArchiveTradeDocument($id);
    }
    if (!$LMS->commitAttachmentChanges($errorCount)) {
        die(trans('Database errors occurred!'));
    }
}

$SESSION->redirect($_SERVER['HTTP_REFERER']);
