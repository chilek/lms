<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$documentType = !empty($_POST['documentType']) ? intval($_POST['documentType']) : null;
$cdate = !empty($_POST['cdate']) ? strtotime($_POST['cdate']) : time();
$customerID = !empty($_POST['customerID']) ? intval($_POST['customerID']) :  null;
$reference = empty($_POST['reference']) ? null : intval($_POST['reference']);
$numberplanlist = array();

$lms = LMS::getInstance();
$db = LMSDB::getInstance();

if ($documentType) {
    $args = array(
        'doctype' => $documentType,
        'cdate' => $cdate,
        'reference' => $reference,
    );
    if (!empty($customerID)) {
        $args['customerid'] = $customerID;
        $customer = $db->GetRow('SELECT divisionid, type FROM customers WHERE id = ?', array($customerID));
        $args['division'] = $customer['divisionid'];
        $args['customertype'] = $customer['type'];
    }
    $numberplanlist = $lms->GetNumberPlans($args);
    if (!$numberplanlist) {
        $numberplanlist = $lms->getSystemDefaultNumberPlan($args);
    }
} else {
    $args = array(
        'cdate' => $cdate,
    );
    $numberplanlist = $lms->getSystemDefaultNumberPlan($args);
}

if ($numberplanlist) {
    foreach ($numberplanlist as &$item) {
        $item['nextNumber'] = docnumber(array(
            'number' => $item['next'],
            'template' => $item['template'],
            'cdate' => $cdate,
            'customerid' => $customerID,
        ));
        $item['period_name'] = $NUM_PERIODS[$item['period']];
    }
    $numberplanlist = array_values($numberplanlist);
}

header('Content-Type: application/json');
die(json_encode($numberplanlist));
