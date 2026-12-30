<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = $_GET['id'];

if ($id) {
    $ownerId = $DB->GetOne(
        'SELECT d.ownerid FROM aliases a JOIN domains d ON d.id = a.domainid WHERE a.id = ?',
        [intval($id)]
    );
    if ($ownerId && !$LMS->checkUserCustomerPermission($ownerId)) {
        access_denied();
    }
}

if ($id) {
    $DB->BeginTrans();
    $DB->Execute('DELETE FROM aliases WHERE id = ?', array($id));
    $DB->Execute('DELETE FROM aliasassignments WHERE aliasid = ?', array($id));
    $DB->CommitTrans();
}

$SESSION->redirect_to_history_entry();
