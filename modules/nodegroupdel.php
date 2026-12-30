<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if (!$DB->GetOne('SELECT 1 FROM nodegroupassignments WHERE nodegroupid = ? 
		LIMIT 1', array($id))) {
        $DB->BeginTrans();
        $DB->Execute('DELETE FROM nodegroups WHERE id = ?', array($id));
//      $DB->Execute('DELETE FROM nodegroupassignments WHERE nodegroupid = ?', array($id));
        if ($SYSLOG) {
            $SYSLOG->AddMessage(
                SYSLOG::RES_NODEGROUP,
                SYSLOG::OPER_DELETE,
                array(SYSLOG::RES_NODEGROUP => $id)
            );
        }
        $DB->CommitTrans();
        $LMS->CompactNodeGroups();
    }
}

$SESSION->redirect('?m=nodegrouplist');
