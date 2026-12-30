<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

use \Lms\KSeF\KSeF;

if (!isset($_GET['id'])) {
    die;
}

$id = intval($_GET['id']);
if (empty($id)) {
    die;
}

$notes = $DB->GetOne(
    'SELECT
        i.notes
    FROM ksefinvoices i
    JOIN vdivisions d ON d.id = i.division_id
    JOIN userdivisions ud ON ud.divisionid = i.division_id
    WHERE i.id = ?
        AND ud.userid = ?',
    [
        $id,
        Auth::GetCurrentUser(),
    ]
);

$SMARTY->assign('id', $id);
$SMARTY->assign('notes', $notes);

$SMARTY->display('ksef/ksefpurchaseinvoicenotes.html');
