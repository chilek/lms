<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$lms = LMS::getInstance();
$customerId = isset($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
$extId = isset($_POST['ext_id']) ? strval(trim($_POST['ext_id'])) : null;
$oldExtId = isset($_POST['old_ext_id']) ? strval($_POST['old_ext_id']) : null;
$serviceProviderId = isset($_POST['service_provider_id']) ? intval($_POST['service_provider_id']) : null;
$oldServiceProviderId = isset($_POST['old_service_provider_id']) ? intval($_POST['old_service_provider_id']) : null;
$error = array();

if (isset($_GET['oper']) && in_array($_GET['oper'], ['add', 'edit', 'del'], true)
    && !AccessRights::getInstance()->checkRights('customeredit', (array) $LMS->GetUserRights(Auth::GetCurrentUser()))) {
    access_denied();
}

if (isset($_GET['oper']) && !empty($customerId) && $lms->checkUserCustomerPermission($customerId)) {
    switch ($_GET['oper']) {
        case 'add':
            // validate service provider
            if (!empty($serviceProviderId)) {
                $extidForProvider = $lms->getCustomerExternalIDs($customerId, $serviceProviderId);
                if (!empty($extidForProvider)) {
                    $error['provider_error'] = trans('Selected service provider has assigned External ID already!');
                }
            } else {
                $error['provider_error'] = trans('No external system!');
            }

            if ($error) {
                die(json_encode($error));
            }

            if (!empty($extId)) {
                $result = $lms->addCustomerExternalID($customerId, $extId, $serviceProviderId);
                if (!empty($result)) {
                    die(json_encode(array('result' => 1)));
                }
            }
            break;
        case 'edit':
            if (!empty($serviceProviderId)) {
                $extidForProvider = $lms->getCustomerExternalIDs($customerId, $serviceProviderId);
                if (!empty($extidForProvider) && !empty($oldServiceProviderId) && $extidForProvider[$serviceProviderId]['serviceproviderid'] != $oldServiceProviderId) {
                    $error['provider_error'] = trans('Selected service provider has assigned External ID already!');
                }
            } else {
                $error['provider_error'] = trans('No external system!');
            }

            if ($error) {
                die(json_encode($error));
            }

            if (!empty($extId)) {
                $result = $lms->updateCustomerExternalID($customerId, $extId, $oldExtId, $serviceProviderId, $oldServiceProviderId);
                if (!empty($result)) {
                    die(json_encode(array('result' => 1)));
                }
            }
            break;
        case 'del':
            if (!empty($serviceProviderId) && !empty($extId)) {
                $lms->deleteCustomerExternalID($customerId, $extId, $serviceProviderId);
            }
            break;
        case 'showextids':
            die(json_encode($serviceproviders));
    }
}

die('[]');
