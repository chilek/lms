<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Cash Registries List');

$allowed = ConfigHelper::checkPrivilege('cash_registry_administration');

if ($allowed) {
    $args = array();
} else {
    $args = array(Auth::GetCurrentUser());
}

$reglist = $DB->GetAll('SELECT cashregs.id AS id, cashregs.name AS name, 
			cashregs.description AS description, disabled,
			(SELECT SUM(value) FROM receiptcontents 
				WHERE cashregs.id = regid) AS balance,
			(SELECT template FROM numberplans 
				WHERE in_numberplanid = numberplans.id ) AS in_template,
			(SELECT template FROM numberplans 
				WHERE out_numberplanid = numberplans.id) AS out_template
		FROM cashregs
		' . ($allowed ? '' : 'JOIN cashrights r ON r.regid = cashregs.id AND (r.rights & 1) > 0 AND r.userid = ?') . '
		ORDER BY cashregs.name', $args);

$listdata['sum'] = 0;
if ($reglist) {
    foreach ($reglist as $row) {
        if (!$row['disabled']) {
            $listdata['sum'] += $row['balance'];
        }
    }
}

$SESSION->add_history_entry();

$SMARTY->assign('reglist', $reglist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('cash/cashreglist.html');
