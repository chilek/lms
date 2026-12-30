<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$cid = intval($_GET['id']);
if (!$LMS->checkUserCustomerPermission($cid)) {
    access_denied();
}

$type = $_GET['type'];
$value = $_GET['value'] ?? null;
$Before = array ("%CID%", "%LongCID%");
$After = array ($cid, sprintf('%04d', $cid));
$payment_title = str_replace($Before, $After, ConfigHelper::getConfig('finances.pay_title', 'Abonament - ID:%CID% %LongCID%'));

$transferform = new LMSTcpdfTransferForm('Transfer form', $pagesize = 'A4', $orientation = 'portrait');
$transferform_common_data = $transferform->GetCommonData(array('customerid' => $cid));

$transferform_custom_data = array(
    'title' => $payment_title,
    'paytype' => PAYTYPE_PAID, // only to hide deadline
    'barcode' => $payment_title,
);

if ($type == LMSTcpdfTransferForm::VALUE_ASSIGNMENTS) {
    //get assignments grouped by currency
    $currency_assignments = $LMS->GetCustomerAssignmentValue($cid);
    if (empty($currency_assignments)) {
        access_denied('Active assignments not found!');
    }

    $form_count = 0;
    $perpage_form_count = 1;
    $form_translateY = 25;
    $currency_assignments_count = count($currency_assignments);
    foreach ($currency_assignments as $cakey => $currency_assignment) {
        $transferform_custom_data['value'] = f_round($currency_assignment['sum']);
        $transferform_custom_data['currency'] = $cakey;
        $transferform_data = $transferform->SetCustomData($transferform_common_data, $transferform_custom_data);

        if ($perpage_form_count == 1) {
            $form_translateY = 25;
        } elseif ($perpage_form_count == 2) {
            $form_translateY = 160;
        }

        $transferform->Draw($transferform_data, 0, $form_translateY);

        $perpage_form_count++;
        $form_count++;
        if ($form_count < $currency_assignments_count && $perpage_form_count == 3) {
            $perpage_form_count = 1;
            $transferform->NewPage();
        }
    }
} else {
    switch ($type) {
        case LMSTcpdfTransferForm::VALUE_BALANCE:
            $payment_value = f_round($transferform_common_data['customerinfo']['balance'] * -1);
            break;
        case LMSTcpdfTransferForm::VALUE_CUSTOM:
            $payment_value = isset($value) ? f_round($value) : 0;
            break;
        default:
            $payment_value = 0;
    }

    $transferform_custom_data['value'] = $payment_value;
    $transferform_data = $transferform->SetCustomData($transferform_common_data, $transferform_custom_data);
    $transferform->Draw($transferform_data, 0, 25);
}

$transferform->WriteToBrowser();
