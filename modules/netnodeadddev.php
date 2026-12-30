<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */
$id = intval($_GET['id']);

$ownerId = $DB->GetOne('SELECT ownerid FROM netnodes WHERE id = ?', array($id));
if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}
$netnode = $LMS->GetNetNode($id);
if (empty($netnode)) {
    $SESSION->redirect('?m=netnodelist');
}

$list = $_GET['list'];
if (!empty($list)) {
    $items = explode(',', $list);
    foreach (Utils::filterIntegers($items) as $it) {
        $ownerId = $DB->GetOne('SELECT ownerid FROM netdevices WHERE id = ?', array($it));
        if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
            continue;
        }
        $currentNetnodeId = $DB->GetOne('SELECT netnodeid FROM netdevices WHERE id = ?', array($it));
        $ownerId = empty($currentNetnodeId) ? null : $DB->GetOne('SELECT ownerid FROM netnodes WHERE id = ?', array($currentNetnodeId));
        if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
            continue;
        }
        $DB->Execute(
            "UPDATE netdevices SET netnodeid=?,address_id=?,longitude=?,latitude=? WHERE id=?",
            array($id,$netnode['address_id'],$netnode['longitude'],$netnode['latitude'],$it)
        );
    }
}

$SESSION->redirect('?m=netnodeinfo&id=' . $id);
