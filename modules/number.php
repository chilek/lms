<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (empty($_GET['id']) || !preg_match('/^[0-9]+$/', $_GET['id']) || !$LMS->checkUserDocumentPermission(intval($_GET['id']))) {
    die;
}

if ($doc = $DB->GetRow('SELECT d.number, d.cdate, d.type, d.customerid, numberplans.template, d.extnumber
			FROM documents d
			JOIN docrights r ON r.doctype = d.type
			LEFT JOIN numberplans ON (d.numberplanid = numberplans.id)
			WHERE d.id = ?
				AND r.userid = ?
				AND (r.rights & ?) > 0', array(intval($_GET['id']), Auth::GetCurrentUser(), DOCRIGHT_VIEW))) {
    $ntempl = docnumber(array(
        'number' => $doc['number'],
        'template' => $doc['template'],
        'customerid' => $doc['customerid'],
        'cdate' => $doc['cdate'],
        'ext_num' => $doc['extnumber'],
    ));

    switch ($doc['type']) {
        case DOC_INVOICE:
            $ntempl = trans('Invoice No. $a', $ntempl);
            break;
        case DOC_RECEIPT:
            $ntempl = trans('Cash Receipt No. $a', $ntempl);
            break;
        case DOC_CNOTE:
            $ntempl = trans('Credit Note No. $a', $ntempl);
            break;
        case DOC_DNOTE:
            $ntempl = trans('Debit Note No. $a', $ntempl);
            break;
    }

    $SMARTY->assign('content', $ntempl);
    $SMARTY->display('dynpopup.html');
}
