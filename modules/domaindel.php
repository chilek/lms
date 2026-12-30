<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = $_GET['id'];

if ($id) {
    $ownerId = $DB->GetOne('SELECT ownerid FROM domains WHERE id = ?', [intval($id)]);
    if ($ownerId && !$LMS->checkUserCustomerPermission($ownerId)) {
        access_denied();
    }
}

if ($id) {
    $DB->BeginTrans();

    if ($DB->Execute('DELETE FROM domains WHERE id = ?', array($id))) {
        $DB->Execute('DELETE FROM aliasassignments WHERE aliasid IN (
			SELECT id FROM aliases WHERE domainid = ?)', array($id));
        $DB->Execute('DELETE FROM aliasassignments WHERE accountid IN (
			SELECT id FROM passwd WHERE domainid = ?)', array($id));
        $DB->Execute('DELETE FROM passwd WHERE domainid = ?', array($id));
        // ...aliases and orphaned aliases
            $DB->Execute('DELETE FROM aliases WHERE domainid = ? 
			OR NOT EXISTS (SELECT 1 FROM aliasassignments
			        WHERE aliasid = aliases.id)', array($id));
    }

    $DB->CommitTrans();
}

$SESSION->redirect('?m=domainlist');
