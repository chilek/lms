<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!ConfigHelper::checkConfig('phpui.invoice_send_dialog', true)) {
    return;
}

$SMARTY->assign(array(
    'invoiceSendContacts' => $LMS->GetCustomerContacts($customerid, CONTACT_EMAIL),
    'invoiceSendCustomerId' => $customerid,
    'invoiceSendDialog' => true,
));
