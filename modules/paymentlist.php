<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Payment List');

$paymentlist = $LMS->GetPaymentList();

$listdata['total'] = $paymentlist['total'];

unset($paymentlist['total']);

$SESSION->add_history_entry();

$SMARTY->assign('paymentlist', $paymentlist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('payment/paymentlist.html');
