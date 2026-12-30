<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['marks'])) {
    $docids = Utils::filterIntegers(array_keys($_POST['marks']));
} elseif (isset($_GET['id'])) {
    if (preg_match('/^[0-9]+$/', $_GET['id'])) {
        $docids = array($_GET['id']);
    }
}

$selectedAttachments = [];
if (!empty($_POST['attachment-marks'])) {
    foreach ($_POST['attachment-marks'] as $documentId => $documentAttachments) {
        $selectedAttachments = array_merge($selectedAttachments, array_keys($documentAttachments));
    }
    $selectedAttachments = Utils::filterIntegers($selectedAttachments);
}

if (!empty($docids)) {
    foreach ($docids as $id) {
        if (!$LMS->DeleteDocument($id, $selectedAttachments)) {
            access_denied();
        }
    }
}

$SESSION->redirect_to_history_entry();
