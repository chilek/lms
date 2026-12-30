<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? 0;

$addvlan = $_POST['addvlan'] ?? array();
$layout['pagetitle'] = trans('VLAN List');

$params['orderby'] = $_GET['orderby'] ?? null;

$vlanlist = $LMS->GetVlanList($params);
$netnodelist = $LMS->GetNetNodes();

if (in_array($action, ['add', 'modify', 'delete'], true)
    && !AccessRights::getInstance()->checkRights('netedit', (array) $LMS->GetUserRights(Auth::GetCurrentUser()))) {
    access_denied();
}

switch ($action) {
    case 'add':
        if (!empty($addvlan['vlanid'])) {
            $LMS->AddVlan($addvlan);
            $SESSION->redirect('?m=vlanlist');
        }
        break;
    case 'modify':
        $vlaninfo = $LMS->GetVlanInfo($id);
        if (empty($vlaninfo)) {
            access_denied();
        }
        $SMARTY->assign('vlaninfo', $vlaninfo);
        if (!empty($id) && isset($addvlan)) {
            $addvlan['id'] = $id;
            $LMS->UpdateVlan($addvlan);
            $SESSION->redirect('?m=vlanlist');
        }
        break;
    case 'delete':
        if (!empty($id)) {
            if (!$LMS->GetVlanInfo($id)) {
                access_denied();
            }
            $LMS->DeleteVlan($id);
            $SESSION->redirect('?m=vlanlist');
        }
        break;
    default:
        break;
}
$SMARTY->assign('action', $action);
$SMARTY->assign('vlanlist', $vlanlist);
$SMARTY->assign('netnodelist', $netnodelist);
$SMARTY->assign('pagetitle', $layout['pagetitle']);
$SMARTY->assign('pagelimit', ConfigHelper::getConfig('phpui.vlanlist_pagelimit', 100));
$SMARTY->display('vlan/vlanlist.html');
