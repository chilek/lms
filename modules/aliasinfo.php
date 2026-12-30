<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$alias = $DB->GetRow('SELECT a.id, a.login, a.domainid, d.name AS domain
		FROM aliases a JOIN domains d ON (a.domainid = d.id)
		WHERE a.id = ?', array(intval($_GET['id'])));

if (!$alias) {
    $SESSION->redirect_to_history_entry();
}

$ownerId = $DB->GetOne(
    'SELECT d.ownerid FROM aliases a JOIN domains d ON d.id = a.domainid WHERE a.id = ?',
    [intval($_GET['id'])]
);
if ($ownerId && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

$alias['accounts'] = $DB->GetAllByKey('SELECT p.id, p.login, d.name AS domain
		FROM passwd p JOIN domains d ON (p.domainid = d.id)
		WHERE p.id IN (SELECT accountid FROM aliasassignments
			WHERE aliasid = ?)', 'id', array($alias['id']));
$mailforwards = $DB->GetAllByKey(
    'SELECT mail_forward
		FROM aliasassignments WHERE aliasid = ? AND accountid IS NULL AND mail_forward <> \'\'',
    'mail_forward',
    array($alias['id'])
);
$alias['mailforwards'] = array();
if (!empty($mailforwards) && count($mailforwards)) {
    foreach ($mailforwards as $mailforward => $idx) {
        $alias['mailforwards'][] = $mailforward;
    }
}

$layout['pagetitle'] = trans('Alias Info: $a', $alias['login'] . '@' . $alias['domain']);

$SESSION->add_history_entry();

$SMARTY->assign('alias', $alias);
$SMARTY->display('alias/aliasinfo.html');
