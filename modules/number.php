<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2017 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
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
