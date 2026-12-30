<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['oper']) && $_GET['oper'] == 'loadtransactionlist') {
    header('Content-Type: text/html');

    if ($SYSLOG && ConfigHelper::checkPrivilege('transaction_logs')
        && isset($_GET['type']) && isset($_GET['id']) && isset($_GET['date'])) {
        $trans = $SYSLOG->GetTransactions(
            array(
                'key' => SYSLOG::getResourceKey(intval($_GET['type'])),
                'value' => intval($_GET['id']),
                'limit' => SYSLOG::getTransactionLimit(),
                'details' => true,
            )
        );

        $SMARTY->assign('transactions', $trans);
        die($SMARTY->fetch('transactionlist.html'));
    }

    die();
}

if (!$SYSLOG) {
    $body = trans('Transaction logging is disabled.');
    $SMARTY->assign('body', $body);
    $SMARTY->display('dialog.html');
    die;
}

$type = isset($_GET['type']) ? intval($_GET['type']) : 0;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$date = isset($_GET['date']) ? intval($_GET['date']) : 0;

$resource = array(
    'type' => $type,
    'id' => $id
);
if (!empty($date)) {
    $resource['date'] = $date;
}

$resource['properties'] = $SYSLOG->GetResourceProperties($resource);
$resource['name'] = SYSLOG::getResourceName($type);

$layout['pagetitle'] = trans('Archived Resource Information');

$SMARTY->assign('resource', $resource);
$SMARTY->display('archive/archiveinfo.html');
