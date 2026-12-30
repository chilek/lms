<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if ($kind == 2) {
    $list = $DB->GetAll(
        'SELECT c.id, c.address, c.zip, c.city, d.account,
		d.name AS d_name, d.shortname AS d_shortname, d.address AS d_address, d.zip AS d_zip, d.city AS d_city, '
        . $DB->Concat('UPPER(c.lastname)', "' '", 'c.name') . ' AS customername,
		COALESCE(SUM(cash.value), 0.00) AS balance
		FROM customerview c 
		LEFT JOIN cash ON (c.id = cash.customerid)
		LEFT JOIN vdivisions d ON (d.id = c.divisionid)
		WHERE deleted = 0'
        . ($customer ? ' AND c.id = ' . $customer : '')
        . ($group ?
        ' AND ' . ($exclgroup ? 'NOT' : '') . '
			EXISTS (SELECT 1 FROM vcustomerassignments a
			WHERE a.customergroupid = ' . $group . ' AND a.customerid = c.id)' : '')
        . ' GROUP BY c.id, c.lastname, c.name, c.address, c.zip, c.city, d.account, d.name,
			d.shortname, d.address, d.zip, d.city'
        . (isset($balance) ? ' HAVING COALESCE(SUM(cash.value), 0.00) < ' . str_replace(',', '.', $balance) : '')
        . ' ORDER BY c.id'
    );
} else {
    $list = $DB->GetCol(
        'SELECT id FROM documents d
		WHERE cdate >= ? AND cdate <= ? AND type = ?'
        . (!empty($_GET['customerid']) ? ' AND d.customerid = ' . intval($_GET['customerid']) : '')
        . (!empty($_GET['numberplanid']) ? ' AND d.numberplanid = ' . intval($_GET['numberplanid']) : '')
        . (!empty($_GET['groupid']) ?
        ' AND ' . (!empty($_GET['groupexclude']) ? 'NOT' : '') . '
			EXISTS (SELECT 1 FROM vcustomerassignments a
				WHERE a.customergroupid = ' . intval($_GET['groupid']) . '
				AND a.customerid = d.customerid)' : '')
        . ' AND NOT EXISTS (
			SELECT 1 FROM vcustomerassignments a
			JOIN excludedgroups e ON (a.customergroupid = e.customergroupid)
			WHERE e.userid = lms_current_user() AND a.customerid = d.customerid)'
        .' AND d.divisionid IN (SELECT divisionid FROM userdivisions WHERE userid = lms_current_user())'
        .' ORDER BY CEIL(cdate/86400), id',
        array($_GET['from'], $_GET['to'], DOC_INVOICE)
    );
}

if (!$list) {
    $SESSION->close();
    die;
}

if ($kind == 2) {
    $document = new LMSEzpdfTransferForm(trans('Form of Cash Transfer'), 'A4', 'landscape');
} else {
    $document = new LMSEzpdfMipTransferForm(trans('Form of Cash Transfer'), 'A4', 'portrait');
}

$count = count($list);
$i = 0;

foreach ($list as $row) {
    if ($kind == 1) {
        $row = $LMS->GetInvoiceContent($row);
        $row['t_number'] = docnumber(array(
            'number' => $row['number'],
            'template' => $row['template'],
            'cdate' => $row['cdate'],
        ));
    }
    $i++;
    $row['last'] = ($i == $count);
    $document->Draw($row);
}

$document->WriteToBrowser();
