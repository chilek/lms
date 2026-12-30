<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$from = !empty($_GET['from']) ? intval($_GET['from']) : 0;
$to = !empty($_GET['to']) ? intval($_GET['to']) : 0;

if ($from == $to || ($_GET['is_sure'] ?? 0) != 1 || !$LMS->CustomergroupExists($from) || !$LMS->CustomergroupExists($to)) {
    $SESSION->redirect_to_history_entry();
    return;
}

if ($DB->BeginTrans() === false) {
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}
$groups = $DB->GetCol('SELECT id FROM customergroups WHERE id IN ? ORDER BY id FOR UPDATE', array(array($from, $to)));
if (count($groups ?: array()) != 2) {
    $DB->RollbackTrans();
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}

if ($DB->Execute(
    'SELECT a.id, a.customerid,
        MAX(dest.id) AS destinationid,
        MAX(CASE WHEN dest.startdate > ?NOW? THEN 1 ELSE 0 END) AS scheduled
    FROM vcustomerassignments a
    JOIN customerview c ON c.id = a.customerid
    LEFT JOIN customerassignments dest ON dest.customergroupid = ? AND dest.customerid = a.customerid AND dest.enddate = 0
    WHERE a.customergroupid = ?
    GROUP BY a.id, a.customerid',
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
        if ($assignment['scheduled']) {
            $DB->RollbackTrans();
            trigger_error(trans('A customer has scheduled membership in the destination group.'), E_USER_WARNING);
            $SESSION->redirect_to_history_entry();
            return;
        }
        if (!$assignment['destinationid']) {
            $newMembers[$assignment['customerid']] = $assignment['customerid'];
        }
    }

    if ($newMembers && $DB->Execute(
        'INSERT INTO customerassignments (customergroupid, customerid)
        SELECT DISTINCT ?, customerid FROM vcustomerassignments WHERE customergroupid = ? AND customerid IN ?',
        array($to, $from, $newMembers)
    ) != count($newMembers)) {
        $DB->RollbackTrans();
        trigger_error(trans('Operation failed!'), E_USER_WARNING);
        $SESSION->redirect_to_history_entry();
        return;
    }

    if ($DB->Execute(
        'UPDATE customerassignments SET enddate = ?NOW? WHERE id IN ? AND enddate = 0',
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
                'SELECT id, customerid FROM customerassignments WHERE customergroupid = ? AND customerid IN ? AND enddate = 0',
                array($to, $newMembers)
            );
            foreach ($added as $assignment) {
                $SYSLOG->AddMessage(SYSLOG::RES_CUSTASSIGN, SYSLOG::OPER_ADD, array(
                    SYSLOG::RES_CUSTASSIGN => $assignment['id'],
                    SYSLOG::RES_CUST => $assignment['customerid'],
                    SYSLOG::RES_CUSTGROUP => $to,
                ));
            }
        }
        foreach ($assignments as $assignment) {
            $SYSLOG->AddMessage(SYSLOG::RES_CUSTASSIGN, SYSLOG::OPER_DELETE, array(
                SYSLOG::RES_CUSTASSIGN => $assignment['id'],
                SYSLOG::RES_CUST => $assignment['customerid'],
                SYSLOG::RES_CUSTGROUP => $from,
            ));
        }
    }
}
if ($DB->CommitTrans() === false) {
    trigger_error(trans('Operation failed!'), E_USER_WARNING);
    $SESSION->redirect_to_history_entry();
    return;
}
$SESSION->redirect('?m=customergroupinfo&id=' . $to);
