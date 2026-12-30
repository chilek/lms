<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$callId = intval(isset($_GET['delete']) || !isset($_GET['edit']) ? $_GET['id'] : ($_POST['callid'] ?? 0));
if ($DB->GetOne('SELECT 1 FROM customercallassignments WHERE customercallid = ?', array($callId))
    && !$DB->GetOne(
        'SELECT 1 FROM customercallassignments a
        JOIN customerview c ON c.id = a.customerid
        WHERE a.customercallid = ?',
        array($callId)
    )) {
    access_denied();
}

if (isset($_GET['delete'])) {
    if (ConfigHelper::checkPrivilege('customer_call_management')) {
        $LMS->deleteCustomerCall($_GET['cid'], $_GET['id']);
        $SESSION->redirect_to_history_entry();
    } else {
        access_denied();
    }
} elseif (isset($_GET['edit'])) {
    if (ConfigHelper::checkPrivilege('customer_call_management')) {
        if (isset($_POST['callid']) && intval($_POST['callid']) && isset($_POST['notes'])) {
            $LMS->updateCustomerCall(
                intval($_POST['callid']),
                array(
                    'notes' => $_POST['notes'],
                    'added-customers' => !empty($_POST['added-customers'])
                        ? Utils::filterIntegers($_POST['added-customers']):
                        array(),
                    'removed-customers' => !empty($_POST['removed-customers'])
                        ? Utils::filterIntegers($_POST['removed-customers'])
                        : array(),
                )
            );
        }
        header('Content-Type: application/json');
        die('[]');
    } else {
        access_denied();
    }
} else {
    $LMS->getCustomerCallContent($callId);
}
