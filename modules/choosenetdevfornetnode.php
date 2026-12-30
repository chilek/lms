<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Select net devices');

$p = $_GET['p'] ?? '';
if ($p == 'main') {
    $list = $DB->GetAll("SELECT n.name, n.id, n.producer, n.model, n.ownerid,
			addr.city as location_city_name, addr.street as location_street_name,
			addr.house as location_house, addr.flat as location_flat
		FROM netdevices n
			LEFT JOIN addresses addr ON n.address_id = addr.id
		WHERE (n.netnodeid IS NULL) OR (n.netnodeid <> ?) AND n.netnodeid IS NULL
		ORDER BY n.name", array($_GET['id']));

    if ($list) {
        global $LMS;

        foreach ($list as $k => $acc) {
            $tmp = array('city_name'     => $acc['location_city_name'],
                        'location_house' => $acc['location_house'],
                        'location_flat'  => $acc['location_flat'],
                        'street_name'    => $acc['location_street_name']);

            $location = location_str($tmp);

            if ($location) {
                $list[$k]['location'] = $location;
            } else if ($acc['ownerid']) {
                $list[$k]['location'] = $LMS->getAddressForCustomerStuff($acc['ownerid']);
            }
        }
    }

    $list['total'] = empty($list) ? 0 : count($list);
    $SMARTY->assign('netdevlist', $list);
}

$SMARTY->assign('objectid', intval($_GET['id']));
$SMARTY->assign('part', $p);
$SMARTY->display('choose/choosenetdevfornetnode.html');
