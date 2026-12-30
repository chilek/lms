<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$data = array(
    'locations' => array(),
    'nodes' => array(),
    'netdevnodes' => array(),
    'voipaccounts' => array(),
    'addresses' => array(),
    'document-separation-groups' => array(),
);

if (isset($_GET['customerid']) && $LMS->checkUserCustomerPermission(intval($_GET['customerid']))) {
    $locationAddressPreselection = ConfigHelper::checkConfig('documents.location_address_preselection');
    $addressesWithOrWithoutEndPoints = $LMS->GetCustomerAddressesWithOrWithoutEndPoints($_GET['customerid'], null);
    if (empty($addressesWithOrWithoutEndPoints)) {
        $addressesWithOrWithoutEndPoints = array();
    }
    $addressesWithEndPoints = array_filter(
        $addressesWithOrWithoutEndPoints,
        function ($address) {
            return !empty($address['endpoints']);
        }
    );
    $addressesWithoutEndPoints = array_filter(
        $addressesWithOrWithoutEndPoints,
        function ($address) {
            return empty($address['endpoints']);
        }
    );

    if ($locationAddressPreselection) {
        $allAddresses = array_merge($addressesWithEndPoints, $addressesWithoutEndPoints);
        $LMS->determineDefaultCustomerAddress($allAddresses);
        $defaultAddress = array_filter(
            $allAddresses,
            function ($address) {
                return !empty($address['default_address']);
            }
        );
        $defaultAddress = reset($defaultAddress);
        $defaultAddressId = $defaultAddress['id'];
        if (isset($addressesWithEndPoints[$defaultAddressId])) {
            $addressesWithEndPoints[$defaultAddressId]['default_address'] = true;
        } else {
            $addressesWithoutEndPoints[$defaultAddressId]['default_address'] = true;
        }
    }
    $data['with-end-points'] = $addressesWithEndPoints;
    $data['without-end-points'] = $addressesWithoutEndPoints;
    $data['nodes'] = $LMS->GetCustomerNodes($_GET['customerid']);
    $data['netdevnodes'] = $LMS->getCustomerNetDevNodes($_GET['customerid']);
    $data['voipaccounts'] = $LMS->GetCustomerVoipAccounts($_GET['customerid']);
    $data['addresses'] = $LMS->getCustomerAddresses($_GET['customerid']);
    $data['document-separation-groups'] = $DB->GetCol(
        'SELECT DISTINCT separatedocument
        FROM assignments
        WHERE customerid = ?
            AND separatedocument IS NOT NULL',
        array(
            $_GET['customerid'],
        )
    );
}

header('Content-Type: application/json');
die(json_encode($data));
