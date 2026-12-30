<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

global $SESSION;

$cid = $SESSION->id;
$Before = array ("%CID%", "%LongCID%");
$After = array ($cid, sprintf('%04d', $cid));
$payment_title = str_replace($Before, $After, ConfigHelper::getConfig('finances.pay_title', 'Abonament - ID:%CID% %LongCID%'));

$transferform = new LMSTcpdfTransferForm('Transfer form', $pagesize = 'A4', $orientation = 'portrait');
$transferform_common_data = $transferform->GetCommonData(array('customerid' => $cid));
$payment_value = str_replace(',', '.', trim($transferform_common_data['customerinfo']['balance'] * -1));

$transferform_custom_data = array(
    'title' => $payment_title,
    'value' => $payment_value,
    'paytype' => PAYTYPE_PAID, // only to hide deadline
    'barcode' => $payment_title,
);

$transferform_custom_data['value'] = $payment_value;
$transferform_data = $transferform->SetCustomData($transferform_common_data, $transferform_custom_data);
$transferform->Draw($transferform_data, 0, 25);
$transferform->WriteToBrowser();
