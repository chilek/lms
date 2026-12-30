<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['id'])) {
    $ids = array($_GET['id']);
} elseif (isset($_POST['marks'])) {
    $ids = $_POST['marks'];
}

$ids = Utils::filterIntegers($ids);
if (!empty($ids)) {
    $DB->BeginTrans();

    $DB->Execute(
        'UPDATE messageitems
        SET status = ?
        WHERE messageid IN ?
            AND status = ?
            AND (customerid IS NULL OR customerid IN (SELECT id FROM customerview))',
        array(
            MSG_CANCELLED,
            $ids,
            MSG_NEW,
        )
    );

    $DB->CommitTrans();
}

$SESSION->redirect_to_history_entry();
