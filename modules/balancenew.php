<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('New Balance');
$SESSION->add_history_entry();

$last = $DB->GetRow('SELECT cash.id AS id, cash.value AS value, cash.currency, cash.currencyvalue,
        taxes.label AS tax, customerid, time, comment, ' . $DB->Concat('UPPER(c.lastname)', "' '", 'c.name') . ' AS customername,
		s.name AS sourcename
		FROM cash 
		LEFT JOIN customerview c ON (customerid = c.id)
		LEFT JOIN taxes ON (taxid = taxes.id)
		LEFT JOIN cashsources s ON (cash.sourceid = s.id)
		WHERE customerid IS NULL OR c.id IS NOT NULL
		ORDER BY cash.id DESC LIMIT 1');

if ($SESSION->is_set('addbnotification')) {
    $notification = $SESSION->get('addbnotification');
} else {
    $notification = ConfigHelper::checkConfig('finances.customer_notify', true) ? 1 : 0;
}

$SMARTY->assign('last', $last);
$SMARTY->assign('notification', $notification);
$SMARTY->assign('currency', Localisation::getDefaultCurrency());
$SMARTY->assign('operation', $SESSION->get('addtype'));
$SMARTY->assign('servicetype', $SESSION->get('addbst'));
$SMARTY->assign('sourceid', $SESSION->get('addsource'));
$SMARTY->assign('comment', $SESSION->get('addbc'));
$SMARTY->assign('taxid', $SESSION->get('addbtax'));
$SMARTY->assign('time', $SESSION->get('addbt'));
$SMARTY->assign('taxeslist', $LMS->GetTaxes());
$SMARTY->assign('customers', $LMS->GetCustomerNames());
$SMARTY->assign('sourcelist', $LMS->getCashSources());
$SMARTY->display('balance/balancenew.html');
