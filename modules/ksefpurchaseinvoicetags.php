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

$tags = $DB->GetAllByKey(
    'SELECT
        t.id,
        t.name
    FROM ksefinvoices i
    JOIN vdivisions d ON d.id = i.division_id
    JOIN userdivisions ud ON ud.divisionid = d.id
    JOIN ksefinvoicetagassignments a ON a.ksef_invoice_id = i.id
    JOIN ksefinvoicetags t ON t.id = a.ksef_invoice_tag_id
    WHERE i.id = ?
        AND ud.userid = ?',
    'id',
    [
        $id,
        Auth::GetCurrentUser(),
    ]
);
if (empty($tags)) {
    $tags = [];
}

$SMARTY->assign('id', $id);
$SMARTY->assign('invoice_tags', $tags);
$SMARTY->assign('tags', $DB->GetAll('SELECT * FROM ksefinvoicetags ORDER BY UPPER(name)'));

$SMARTY->display('ksef/ksefpurchaseinvoicetags.html');
