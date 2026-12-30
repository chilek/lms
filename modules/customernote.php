<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['oper'])) {
    $customerId = $_GET['oper'] == 'add'
        ? $_POST['customerid']
        : $DB->GetOne(
            'SELECT customerid FROM customernotes WHERE id = ?',
            [intval($_GET['oper'] == 'del' ? $_GET['id'] : $_POST['noteid'])]
        );
    if (!$LMS->checkUserCustomerPermission(intval($customerId))) {
        die('[]');
    }

    switch ($_GET['oper']) {
        case 'add':
            if ($noteid = $LMS->addCustomerNote($_POST)) {
                die(json_encode($LMS->getCustomerNote($noteid)));
            }
            break;
        case 'update':
            if ($LMS->updateCustomerNote($_POST)) {
                die(json_encode($LMS->getCustomerNote($_POST['noteid'])));
            }
            break;
        case 'del':
            $LMS->delCustomerNote($_GET['id']);
            break;
    }
}

die('[]');
