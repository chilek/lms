<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */


$id = intval($_GET['id']);

$registry = $DB->GetRow(
    'SELECT
        reg.id AS id,
        reg.name AS name,
        reg.description AS description,
        i.template AS in_template,
        o.template AS out_template,
        disabled,
        balanceexclude,
        cashsourceid,
        receiptdatesource,
        cs.name AS cashsourcename
    FROM cashregs reg
    LEFT JOIN numberplans i ON in_numberplanid = i.id
    LEFT JOIN numberplans o ON out_numberplanid = o.id
    LEFT JOIN cashsources cs ON cs.id = reg.cashsourceid
    WHERE reg.id = ?',
    array($id)
);

if (!$registry) {
    $SESSION->redirect('?m=cashreglist');
}

$registry['rights'] = $DB->GetAllByKey(
    'SELECT
        u.id,
        u.name,
        u.rname,
        u.login,
        u.deleted,
        (CASE WHEN u.access = 1 AND u.accessfrom <= ?NOW? AND (u.accessto >= ?NOW? OR u.accessto = 0) THEN 1 ELSE 0 END) AS access,
        r.rights
    FROM vusers u
    LEFT JOIN cashrights r ON r.userid = u.id
    WHERE r.regid IS NULL OR r.regid = ?
    ORDER BY u.rname',
    'id',
    array($id)
);

$layout['pagetitle'] = trans('Cash Registry Info: $a', htmlspecialchars($registry['name']));

$SESSION->add_history_entry();

$SMARTY->assign('registry', $registry);
$SMARTY->display('cash/cashreginfo.html');
