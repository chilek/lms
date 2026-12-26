<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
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
