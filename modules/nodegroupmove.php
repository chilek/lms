<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$from = !empty($_GET['from']) ? intval($_GET['from']) : 0;
$to = !empty($_GET['to']) ? intval($_GET['to']) : 0;

if ($from == $to || ($_GET['is_sure'] ?? 0) != 1 || !$from || !$to) {
    $SESSION->redirect_to_history_entry();
    return;
}

if ($DB->BeginTrans() === false) {
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}
$groups = $DB->GetCol('SELECT id FROM nodegroups WHERE id IN ? ORDER BY id FOR UPDATE', array(array($from, $to)));
if (count($groups ?: array()) != 2) {
    $DB->RollbackTrans();
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}

if ($DB->Execute(
    'SELECT DISTINCT a.id, a.nodeid, CASE WHEN EXISTS (SELECT 1 FROM nodegroupassignments dest
        WHERE dest.nodegroupid = ? AND dest.nodeid = a.nodeid) THEN 1 ELSE 0 END AS atdestination
    FROM nodegroupassignments a
    JOIN nodes n ON n.id = a.nodeid
    LEFT JOIN customerview c ON c.id = n.ownerid
    WHERE a.nodegroupid = ? AND (n.ownerid IS NULL OR c.id IS NOT NULL)',
    array($to, $from)
) === false) {
    $DB->RollbackTrans();
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}
$assignments = $DB->GetAll();
if ($assignments) {
    $newMembers = array();
    foreach ($assignments as $assignment) {
        if (!$assignment['atdestination']) {
            $newMembers[$assignment['nodeid']] = $assignment['nodeid'];
        }
    }

    if ($newMembers && $DB->Execute(
        'INSERT INTO nodegroupassignments (nodegroupid, nodeid)
        SELECT DISTINCT ?, nodeid FROM nodegroupassignments WHERE nodegroupid = ? AND nodeid IN ?',
        array($to, $from, $newMembers)
    ) != count($newMembers)) {
        $DB->RollbackTrans();
        trigger_error(trans('Operation failed!'), E_USER_WARNING);
        $SESSION->redirect_to_history_entry();
        return;
    }

    if ($DB->Execute(
        'DELETE FROM nodegroupassignments WHERE id IN ?',
        array(array_column($assignments, 'id'))
    ) != count($assignments)) {
        $DB->RollbackTrans();
        trigger_error(trans('Operation failed!'), E_USER_WARNING);
        $SESSION->redirect_to_history_entry();
        return;
    }

    if ($SYSLOG) {
        if ($newMembers) {
            $added = $DB->GetAll(
                'SELECT id, nodeid FROM nodegroupassignments WHERE nodegroupid = ? AND nodeid IN ?',
                array($to, $newMembers)
            );
            foreach ($added as $assignment) {
                $SYSLOG->AddMessage(SYSLOG::RES_NODEGROUPASSIGN, SYSLOG::OPER_ADD, array(
                    SYSLOG::RES_NODEGROUPASSIGN => $assignment['id'],
                    SYSLOG::RES_NODE => $assignment['nodeid'],
                    SYSLOG::RES_NODEGROUP => $to,
                ));
            }
        }
        foreach ($assignments as $assignment) {
            $SYSLOG->AddMessage(SYSLOG::RES_NODEGROUPASSIGN, SYSLOG::OPER_DELETE, array(
                SYSLOG::RES_NODEGROUPASSIGN => $assignment['id'],
                SYSLOG::RES_NODE => $assignment['nodeid'],
                SYSLOG::RES_NODEGROUP => $from,
            ));
        }
    }
}
if ($DB->CommitTrans() === false) {
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}
$SESSION->redirect('?m=nodegroupinfo&id=' . $to);
