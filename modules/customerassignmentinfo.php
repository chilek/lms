<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$a = $DB->GetRow(
    'SELECT a.invoice, a.settlement,
        a.numberplanid, a.paytime, a.paytype, n.template, n.period, a.attribute,
        d.number AS docnumber, d.type AS doctype, d.cdate,
        n2.template AS numtemplate, a.customerid,
        a.separatedocument, a.separateitem,
        t.value, t.flags,
        (CASE WHEN l.flags IS NULL
            THEN (CASE WHEN t.flags & ? > 0 THEN 1 ELSE 0 END)
            ELSE (CASE WHEN l.flags & ? > 0 THEN 1 ELSE 0 END)
        END) AS splitpayment,
        (CASE WHEN l.flags IS NULL
            THEN (CASE WHEN t.flags & ? > 0 THEN 1 ELSE 0 END)
            ELSE (CASE WHEN l.flags & ? > 0 THEN 1 ELSE 0 END)
        END) AS netflag,
        (CASE WHEN l.taxcategory IS NULL THEN t.taxcategory ELSE l.taxcategory END) AS taxcategory
    FROM assignments a
    LEFT JOIN numberplans n ON (n.id = a.numberplanid)
    LEFT JOIN documents d ON d.id = a.docid
    LEFT JOIN numberplans n2 ON n2.id = d.numberplanid
    LEFT JOIN tariffs t ON t.id = a.tariffid
    LEFT JOIN liabilities l ON l.id = a.liabilityid
    WHERE a.id = ?
        AND EXISTS (SELECT 1 FROM customerview c WHERE c.id = a.customerid)',
    array(
        TARIFF_FLAG_SPLIT_PAYMENT,
        LIABILITY_FLAG_SPLIT_PAYMENT,
        TARIFF_FLAG_NET_ACCOUNT,
        LIABILITY_FLAG_NET_ACCOUNT,
        $_GET['id'],
    )
);

if (!empty($a['template'])) {
    $a['numberplan'] = $a['template'] . ' (' . $NUM_PERIODS[$a['period']] . ')';
}

if (!empty($a['docnumber'])) {
    $a['docnumber'] = docnumber(array(
       'number' => $a['docnumber'],
       'template' => $a['numtemplate'],
       'cdate' => $a['cdate'],
       'customerid' => empty($a['customerid']) ? null : $a['customerid'],
    ));
    $a['document'] = trans(
        '$a no. $b issued on $c',
        $DOCTYPES[$a['doctype']],
        $a['docnumber'],
        date('Y/m/d', $a['cdate'])
    );
}

$a['paytypename'] = !empty($a['paytype']) && isset($PAYTYPES[$a['paytype']]) ? $PAYTYPES[$a['paytype']]['label'] : '';

$SMARTY->assign('assignment', $a);
$SMARTY->display('customer/customerassignmentinfoshort.html');
