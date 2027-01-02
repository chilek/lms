<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->PaymentExists($_GET['id'])) {
    $SESSION->redirect('?m=paymentlist');
}

$payment = $LMS->GetPayment($_GET['id']);

$layout['pagetitle'] = trans('Payment Info: $a', htmlspecialchars($payment['name']));

$SESSION->add_history_entry();

$SMARTY->assign('payment', $payment);
$SMARTY->display('payment/paymentinfo.html');
