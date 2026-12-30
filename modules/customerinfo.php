<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$customerid = intval($_GET['id']);

if (isset($_GET['action'])) {
    header('Content-type: application/json');

    $restrictive_sensitive_data_access = ConfigHelper::checkConfig('customers.restrictive_sensitive_data_access');

    if (ConfigHelper::checkPrivilege('customer_sensitive_data_view', !$restrictive_sensitive_data_access) && ConfigHelper::checkPrivilege('hide_customer_sensitive_data', !$restrictive_sensitive_data_access)) {
        die('[]');
    }

    switch ($_GET['action']) {
        case 'get_sensitive_data':
            $sensitive_data = $LMS->getCustomerSensitiveData($customerid);
            if (empty($sensitive_data)) {
                $sensitive_data = array();
            }

            if ($SYSLOG) {
                $args = array(
                    SYSLOG::RES_USER => Auth::GetCurrentUser(),
                    SYSLOG::RES_CUST => $customerid,
                );
                foreach ($sensitive_data as $key => $value) {
                    $args[$key] = $value;
                }

                $SYSLOG->addMessage(SYSLOG::RES_CUST, SYSLOG::OPER_GET, $args);
            }

            die(json_encode($sensitive_data));
            break;
    }

    die('[]');
}

$LMS->InitXajax();

if (!isset($_POST['xjxfun'])) {
    $visible_panels = $SESSION->get_persistent_setting('customerinfo-visible-panels');
    $SMARTY->assign('visible_panels', $visible_panels);

    include(MODULES_DIR . '/customer.inc.php');
    require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'customerconsents.php');
    require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'customercontacttypes.php');

    //if($customerinfo['cutoffstop'] > mktime(0,0,0))
    //        $customerinfo['cutoffstopnum'] = floor(($customerinfo['cutoffstop'] - mktime(23,59,59))/86400);

    $SESSION->add_history_entry();

    $layout['pagetitle'] = trans('Customer Info: $a', htmlspecialchars($customerinfo['customername']));
} else {
    $customerinfo = array(
        'id' => $customerid,
    );
}

$hook_data = $LMS->executeHook(
    'customerinfo_before_display',
    array(
        'customerinfo' => $customerinfo,
        'smarty' => $SMARTY,
    )
);
$customerinfo = $hook_data['customerinfo'];

$SMARTY->assign('xajax', $LMS->RunXajax());
$SMARTY->assign('customerinfo_sortable_order', $SESSION->get_persistent_setting('customerinfo-sortable-order'));
$SMARTY->display('customer/customerinfo.html');
