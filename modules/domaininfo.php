<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = $_GET['id'];

$domain = $DB->GetRow('SELECT d.id, d.name, d.ownerid, d.description, d.mxbackup, d.type,
		(SELECT COUNT(*) FROM passwd WHERE domainid = d.id) AS accountcnt, 
		(SELECT COUNT(*) FROM records WHERE domain_id = d.id) AS recordscnt,
		(SELECT COUNT(*) FROM aliases WHERE domainid = d.id) AS aliascnt, '
        . $DB->Concat('lastname', "' '", 'c.name') . ' AS customername
		FROM domains d
		LEFT JOIN customers c ON (d.ownerid = c.id)
		WHERE d.id = ?', array($id));

if (!$domain) {
    $SESSION->redirect_to_history_entry();
}

if (!empty($domain['ownerid']) && !$LMS->checkUserCustomerPermission($domain['ownerid'])) {
    access_denied();
}

$layout['pagetitle'] = trans('Domain Info: $a', $domain['name']);

$SESSION->add_history_entry();

$SMARTY->assign('domain', $domain);
$SMARTY->display('domain/domaininfo.html');
