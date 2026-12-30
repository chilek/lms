<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$did = intval($_GET['did']);

foreach (array($id, $DB->GetOne('SELECT netnodeid FROM netdevices WHERE id = ?', array($did))) as $netnodeId) {
    $ownerId = empty($netnodeId) ? null : $DB->GetOne('SELECT ownerid FROM netnodes WHERE id = ?', array($netnodeId));
    if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
        access_denied();
    }
}
$ownerId = $DB->GetOne('SELECT ownerid FROM netdevices WHERE id = ?', array($did));
if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

if (!empty($id)) {
    $DB->Execute(
        "UPDATE netdevices
        SET netnodeid = ?
        WHERE id = ?",
        array(
            null,
            $did,
        )
    );
    $SESSION->redirect('?m=netnodeinfo&id=' . $id);
} else {
    $SESSION->redirect('?m=netnodelist');
}
