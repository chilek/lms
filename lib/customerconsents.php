<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$supportedCustomerConsents = ConfigHelper::getConfig('customers.supported_consents', '', true);
$supportedCustomerConsents = array_flip(preg_split('/(\r?\n|\s*[;,]\s*|\s+)/', $supportedCustomerConsents, 0, PREG_SPLIT_NO_EMPTY));

if (!empty($supportedCustomerConsents)) {
    $CCONSENTS = array_filter(
        $CCONSENTS,
        function ($consent) use ($supportedCustomerConsents) {
            if (is_array($consent)) {
                return isset($supportedCustomerConsents[$consent['name']]);
            } else {
                return true;
            }
        }
    );

    if (isset($SMARTY)) {
        $SMARTY->assign('_CCONSENTS', $CCONSENTS);
    }
}
