<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

// LEFT join with domains for bckward compat.
$account = $DB->GetRow('SELECT p.*, d.name AS domain, '
        . $DB->Concat('c.lastname', "' '", 'c.name') . ' AS customername 
		FROM passwd p
		LEFT JOIN domains d ON (p.domainid = d.id)
		LEFT JOIN customers c ON (c.id = p.ownerid)
		WHERE p.id = ?', array(intval($_GET['id'])));

if (!$account) {
    $SESSION->redirect_to_history_entry();
}

if (!empty($account['ownerid']) && !$LMS->checkUserCustomerPermission($account['ownerid'])) {
    access_denied();
}

$account['aliases'] = $DB->GetAll('SELECT a.id, a.login, d.name AS domain 
		FROM aliases a JOIN domains d ON (a.domainid = d.id)
		WHERE a.id IN (SELECT aliasid FROM aliasassignments
			WHERE accountid = ?)', array($account['id']));

$SESSION->add_history_entry();

$layout['pagetitle'] = trans('Account Info: $a', $account['login'] . '@' . $account['domain']);

$SMARTY->assign('account', $account);
$SMARTY->display('account/accountinfo.html');
