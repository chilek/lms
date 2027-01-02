<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$ownerId = $DB->GetOne('SELECT ownerid FROM netnodes WHERE id = ?', array($id));
if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

if ($api) {
    if (!$LMS->NetNodeExists($id)) {
        $SESSION->close();
        die;
    }
} elseif (!$LMS->NetNodeExists($id)) {
    $SESSION->redirect('?m=netnodelist');
}

$errorCount = $DB->GetErrorCount();
if ($DB->BeginTrans() === false) {
    die(trans('Database errors occurred!'));
}

$result = $LMS->NetNodeDelete($id, false);

if ($result === false) {
    $LMS->rollbackAttachmentChanges();
} else {
    $LMS->CleanupProjects();
    $result = $LMS->commitAttachmentChanges($errorCount) && $result;
}

if ($api) {
    if ($result) {
        header('Content-Type: application/json');
        echo json_encode(array('id' => $id));
    }
    $SESSION->close();
    die;
} else {
    $SESSION->redirect('?m=netnodelist');
}
