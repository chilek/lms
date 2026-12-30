<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if (!$LMS->checkUserDocumentPermission($id)) {
        access_denied();
    }

    if ($LMS->isDocumentPublished($id) && !ConfigHelper::checkConfig('privileges.superuser')) {
        return;
    }

    if ($LMS->isArchiveDocument($id)) {
        return;
    }

    $DB->BeginTrans();
    $LMS->DebitNoteDelete($id);
    $DB->CommitTrans();
}

$SESSION->redirect('?m=notelist');
