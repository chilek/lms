<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->checkUserDocumentPermission(intval($_GET['id']))) {
    access_denied();
}

if ($doc = $DB->GetRow('SELECT number, cdate, numberplans.template, extnumber, paytime, paytype, customerid,
		documents.type
	FROM documents
	LEFT JOIN numberplans ON (numberplanid = numberplans.id)
	WHERE documents.id = ?', array($_GET['id']))) {
        $doc['ntempl'] = docnumber(array(
            'number' => $doc['number'],
            'template' => $doc['template'],
            'cdate' => $doc['cdate'],
            'ext_num' => $doc['extnumber'],
            'customerid' => $doc['customerid'],
        ));
        $doc['pdate'] = $doc['cdate'] + ($doc['paytime'] * 86400);
        $doc['paytypename'] = isset($PAYTYPES[$doc['paytype']]) ? $PAYTYPES[$doc['paytype']]['label'] : trans('undefined');
        $SMARTY->assign('invoice', $doc);
        $SMARTY->display('invoice/invoiceinfoshort.html');
}
