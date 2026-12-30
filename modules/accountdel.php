<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = $_GET['id'];

if ($id) {
    $ownerId = $DB->GetOne('SELECT ownerid FROM passwd WHERE id = ?', [intval($id)]);
    if ($ownerId && !$LMS->checkUserCustomerPermission($ownerId)) {
        access_denied();
    }
}

if ($id) {
    $DB->BeginTrans();

    if ($DB->Execute('DELETE FROM passwd WHERE id = ?', array($id))) {
        // alias-account assignments...
        $DB->Execute('DELETE FROM aliasassignments WHERE accountid = ?', array($id));
        // ...and orphaned aliases
        $DB->Execute('DELETE FROM aliases 
			WHERE NOT EXISTS (SELECT 1 FROM aliasassignments 
				WHERE aliasid = aliases.id)');
    }

    $DB->CommitTrans();
}

$SESSION->redirect('?m=accountlist');
