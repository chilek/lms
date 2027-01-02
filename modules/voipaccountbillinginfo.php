<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!preg_match('/^[0-9]+$/', $_GET['id'])) {
    $SESSION->redirect('?m=voipaccountbillinglist');
} else {
    $billing_id = $_GET['id'];
}

$cdr = $DB->GetRow('SELECT
						c.id, caller, callee, call_start_time, totaltime, billedtime, price, c.status, c.direction, c.type,
						callervoipaccountid, calleevoipaccountid, caller_flags, callee_flags, caller_prefix_group, callee_prefix_group,
						a1.ownerid AS callerownerid, ' . $DB->Concat('c1.lastname', "' '", 'c1.name') . ' AS callercustomername,
						a2.ownerid AS calleeownerid, ' . $DB->Concat('c2.lastname', "' '", 'c2.name') . ' AS calleecustomername
					FROM
						voip_cdr c
						LEFT JOIN voipaccounts a1 ON a1.id = c.callervoipaccountid
						LEFT JOIN customers c1 ON c1.id = a1.ownerid AND EXISTS (SELECT 1 FROM customerview cv WHERE cv.id = c1.id)
						LEFT JOIN voipaccounts a2 ON a2.id = c.calleevoipaccountid
						LEFT JOIN customers c2 ON c2.id = a2.ownerid AND EXISTS (SELECT 1 FROM customerview cv WHERE cv.id = c2.id)
					WHERE
						c.id = ?
						AND (a1.ownerid IS NULL AND a2.ownerid IS NULL OR c1.id IS NOT NULL OR c2.id IS NOT NULL)', array($billing_id));

if (empty($cdr)) {
    access_denied();
}

$SMARTY->assign('cdr', $cdr);
$SMARTY->display('voipaccount/voipaccountbillinginfo.html');
