<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!isset($_POST['id'])) {
    die;
}
if (is_array($_POST['id'])) {
    $ids = $_POST['id'];
} else {
    $ids = array($_POST['id']);
}

$customernames = array();
foreach ($ids as $id) {
    if (!($id = intval($id)) || !$LMS->checkUserCustomerPermission($id)) {
        continue;
    }
    $customername = $LMS->GetCustomerName($id);
    if (!empty($customername)) {
        $customernames[$id] = htmlspecialchars($customername);
    }
}
header('Content-Type: application/json');

if (empty($customernames)) {
    echo json_encode(array('error' => trans("Not exists")));
} else {
    echo json_encode(array('customernames' => $customernames));
}

die;
