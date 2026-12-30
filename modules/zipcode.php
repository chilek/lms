<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

header('Content-Type: text/plain');

if (!empty($_GET['countryid']) && $LMS->GetCountryName($_GET['countryid']) != 'Poland') {
    die;
}

if (!isset($_GET['house']) || (!isset($_GET['city']) && !isset($_GET['cityid']))) {
    die;
}

if (!empty($_GET['cityid'])) {
    $params['cityid'] = $_GET['cityid'];
    if (!empty($_GET['streetid'])) {
        $params['streetid'] = $_GET['streetid'];
    }
} elseif (!empty($_GET['city'])) {
    $params['city'] = $_GET['city'];
    if (!empty($_GET['street'])) {
        $params['street'] = $_GET['street'];
    } else {
        die;
    }
}
if (empty($_GET['house'])) {
    die;
}
$params['house'] = $_GET['house'];

if (isset($_GET['provider'])) {
    $params['provider'] = $_GET['provider'];
    echo $LMS->GetZipCode($params);
    die;
}
