<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$lms = LMS::getInstance();
$error = array();

function checkNetDevMacPermission($netdevid)
{
    global $DB, $LMS;

    $ownerId = $DB->GetOne('SELECT ownerid FROM netdevices WHERE id = ?', array(intval($netdevid)));
    return empty($ownerId) || $LMS->checkUserCustomerPermission($ownerId);
}

if (isset($_GET['oper'])) {
    switch ($_GET['oper']) {
        case 'add':
            $params = $_POST;
            $netdevid = intval($params['netdevid']);
            $label = (!empty($params['label']) ? trim($params['label']) : null);
            $mac = (!empty($params['mac']) ? strtoupper(trim($params['mac'])) : null);
            $main = intval($params['main']);

            // validate mac
            if (!empty($mac)) {
                if (!check_mac($mac)) {
                    $error['mac_error'] = trans('Incorrect MAC address!');
                } elseif ($lms->getNetDevByMac($mac)) {
                    $error['mac_error'] = trans('MAC address already exists!');
                }
            } else {
                $error['mac_error'] = trans('No MAC address!');
            }

            // validate main mac
            if ($main && $lms->getNetDevMacs($netdevid, 1)) {
                $error['main_error'] = trans('Primary MAC already exists!');
            }

            // validate label
            if (!empty($label)) {
                $netdevLabels = $lms->getNetDevMacLabels($netdevid);
                if (isset($netdevLabels[$label])) {
                    $error['label_error'] = trans('MAC label already exists for the network device!');
                }
            } else {
                $error['label_error'] = trans('No label!');
            }

            $netdevMacData = compact("netdevid", "label", "mac", "main");

            $hook_data = $lms->executeHook(
                'netdevmacadd_validation_before_update',
                array(
                    'netdev_mac_data' => $netdevMacData,
                    'error' => $error
                )
            );
            $netdevMacData = $hook_data['netdev_mac_data'];
            $error = $hook_data['error'];

            if ($error) {
                die(json_encode($error));
            }

            if (!checkNetDevMacPermission($netdevid)) {
                die('[]');
            }

            $macid = $lms->addNetDevMac($netdevMacData);

            if ($macid) {
                $netdevMacData = $lms->getNetDevMac($macid);

                $hook_data = $lms->executeHook(
                    'netdevmacadd_after_update',
                    array(
                        'netdev_mac_data' => $netdevMacData,
                    )
                );

                die(json_encode($netdevMacData));
            }
            break;
        case 'edit':
            $params = $_POST;
            $macid = intval($params['macid']);
            $netdevid = intval($params['netdevid']);
            $label = (!empty($params['label']) ? trim($params['label']) : null);
            $mac = (!empty($params['mac']) ? strtoupper(trim($params['mac'])) : null);
            $main = intval($params['main']);

            $oldMacData = $lms->getNetDevMac($macid);
            // validate mac
            if (!empty($mac)) {
                if (!check_mac($mac)) {
                    $error['mac_error'] = trans('Incorrect MAC address!');
                } elseif ($lms->getNetDevByMac($mac) && $oldMacData['mac'] != $mac) {
                    $error['mac_error'] = trans('MAC address already exists!');
                }
            } else {
                $error['mac_error'] = trans('No MAC address!');
            }

            // validate label
            if (!empty($label)) {
                $netdevLabels = $lms->getNetDevMacLabels($netdevid);
                if (isset($netdevLabels[$label]) && $oldMacData['label'] != $label) {
                    $error['label_error'] = trans('MAC label already exists for the network device!');
                }
            } else {
                $error['label_error'] = trans('No label!');
            }

            $netdevMacData = compact("macid", "netdevid", "label", "mac", "main");

            $hook_data = $lms->executeHook(
                'netdevmacedit_validation_before_update',
                array(
                    'netdev_mac_data' => $netdevMacData,
                    'error' => $error
                )
            );
            $netdevMacData = $hook_data['netdev_mac_data'];
            $error = $hook_data['error'];

            if ($error) {
                die(json_encode($error));
            }

            $mac = $lms->getNetDevMac($macid);
            if (empty($mac) || !checkNetDevMacPermission($mac['netdevid'])) {
                die('[]');
            }

            $macid = $lms->updateNetDevMac($netdevMacData);

            if ($macid) {
                $netdevMacData = $lms->getNetDevMac($macid);

                $hook_data = $lms->executeHook(
                    'netdevmacedit_after_update',
                    array(
                        'netdev_mac_data' => $netdevMacData,
                    )
                );

                die(json_encode($netdevMacData));
            }
            break;
        case 'del':
            $mac = $lms->getNetDevMac(intval($_GET['id']));
            if (empty($mac) || !checkNetDevMacPermission($mac['netdevid'])) {
                die('[]');
            }

            $lms->delNetDevMac($_GET['id']);
            break;
        case 'showlabels':
            die(json_encode($lms->GetNetdevsMacLabels()));
            break;
    }
}

die('[]');
