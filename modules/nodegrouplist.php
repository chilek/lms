<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GroupList()
{
    $DB = LMSDB::getInstance();
 
    if ($nodegrouplist = $DB->GetAll(
        'SELECT id, name, description, prio,
        (SELECT COUNT(*)
            FROM nodegroupassignments
            WHERE nodegroupid = nodegroups.id
        ) AS nodescount
        FROM nodegroups ORDER BY prio ASC, name ASC'
    )) {
        $nodegrouplist['total'] = count($nodegrouplist);
        $nodegrouplist['nodestotal'] = 0;

        foreach ($nodegrouplist as $row) {
            if (is_array($row)) {
                $nodegrouplist['nodestotal'] += $row['nodescount'];
            }
        }
    }

    return $nodegrouplist;
}

if (isset($_POST['nodegroupids'])) {
    if (!AccessRights::getInstance()->checkRights('nodegroupmove', $LMS->GetUserRights(Auth::GetCurrentUser()))) {
        access_denied();
    }
    $nodegroupids = $_POST['nodegroupids'];
    if (empty($nodegroupids)) {
        die;
    }
    foreach ($nodegroupids as $idx => $nodegroupid) {
        $DB->Execute(
            'UPDATE nodegroups SET prio = ? WHERE id = ?',
            array($idx + 1, $nodegroupid)
        );
        if ($SYSLOG) {
            $args = array(
                SYSLOG::RES_NODEGROUP => $nodegroupid,
                'prio' => $idx + 1,
            );
            $SYSLOG->AddMessage(SYSLOG::RES_NODEGROUP, SYSLOG::OPER_UPDATE, $args);
        }
    }
    header('Content-Type: application/json');
    echo json_encode(array('result' => 'OK'));
    die;
}

$layout['pagetitle'] = trans('Node Groups List');

$nodegrouplist = GroupList();

$listdata['total'] = empty($nodegrouplist) ? 0 : $nodegrouplist['total'];
$listdata['nodestotal'] = empty($nodegrouplist) ? 0 : $nodegrouplist['nodestotal'];

unset($nodegrouplist['total']);
unset($nodegrouplist['nodestotal']);

$SMARTY->assign('nodegrouplist', $nodegrouplist);
$SMARTY->assign('listdata', $listdata);

$SMARTY->display('node/nodegrouplist.html');
