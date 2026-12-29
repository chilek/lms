<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

if (!($id = $DB->GetOne('SELECT id FROM nodegroups WHERE id = ?', array(intval($_GET['id']))))) {
    $SESSION->redirect('?m=nodegrouplist');
}

$membersnetid = $_GET['membersnetid'] ?? 0;
$othersnetid = $_GET['othersnetid'] ?? 0;

$nodegroup = $LMS->GetNodeGroup($id, $membersnetid);
$nodes = $LMS->GetNodesWithoutGroup($id, $othersnetid);

$layout['pagetitle'] = trans('Group Edit: $a', $nodegroup['name']);

if (isset($_POST['nodegroup'])) {
    $nodegroupedit = $_POST['nodegroup'];

    foreach ($nodegroupedit as $key => $value) {
        $nodegroupedit[$key] = trim($value);
    }

    $nodegroupedit['id'] = $_GET['id'];

    if ($nodegroupedit['name'] == '') {
        $error['name'] = trans('Group name required!');
    } elseif (mb_strlen($nodegroupedit['name']) > 255) {
        $error['name'] = trans('Group name is too long!');
    } elseif (!preg_match('/^[\._\-0-9\pL]+$/u', $nodegroupedit['name'])) {
        $error['name'] = trans('Invalid chars in group name!');
    } elseif (($existingId = $LMS->getNodeGroupIdByName($nodegroupedit['name'])) && $existingId != $id) {
        $error['name'] = trans('Group with name $a already exists!', $nodegroupedit['name']);
    }

    if (!$error) {
        $args = array(
            'name' => $nodegroupedit['name'],
            'description' => $nodegroupedit['description'],
            SYSLOG::RES_NODEGROUP => $nodegroupedit['id']
        );
        $updated = $LMS->DB->Execute('UPDATE nodegroups SET name=?, description=?
				WHERE id=?', array_values($args));
        if ($updated === false) {
            $error['name'] = trans('Operation failed!');
        } else {
            if ($SYSLOG && $updated) {
                $SYSLOG->AddMessage(SYSLOG::RES_NODEGROUP, SYSLOG::OPER_UPDATE, $args);
            }
            $SESSION->redirect('?m=nodegroupinfo&id=' . $id);
        }
    }

    $nodegroup['description'] = $nodegroupedit['description'];
    $nodegroup['name'] = $nodegroupedit['name'];
    $SMARTY->assign('error', $error);
}

$SESSION->add_history_entry();

$SMARTY->assign('nodegroup', $nodegroup);
$SMARTY->assign('nodes', $nodes);
$SMARTY->assign('nodescount', empty($nodes) ? 0 : count($nodes));
$SMARTY->assign('networks', $LMS->GetNetworks());
$SMARTY->assign('nodegroups', $LMS->GetNodeGroupNames());
$SMARTY->assign('membersnetid', $membersnetid ?? 0);
$SMARTY->assign('othersnetid', $othersnetid ?? 0);

$SMARTY->display('node/nodegroupedit.html');
