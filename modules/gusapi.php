<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!isset($_GET['searchtype']) || empty($_GET['searchdata'])) {
    return;
}

if (!in_array(
    $_GET['searchtype'],
    array(
        Utils::GUS_REGON_API_SEARCH_TYPE_TEN,
        Utils::GUS_REGON_API_SEARCH_TYPE_REGON,
        Utils::GUS_REGON_API_SEARCH_TYPE_RBE,
    )
)) {
    return;
}

$result = Utils::getGusRegonData($_GET['searchtype'], $_GET['searchdata']);

header('Content-Type: application/json');

if (is_int($result)) {
    switch ($result) {
        case Utils::GUS_REGON_API_RESULT_BAD_KEY:
            die(json_encode(array('error' => trans('Bad REGON API key!'))));
        case Utils::GUS_REGON_API_RESULT_NO_DATA:
            die(json_encode(array('warning' => trans("No data found in REGON database!"))));
    }
} elseif (is_string($result)) {
    die(json_encode(array('error' => $result)));
} else {
    die(json_encode($result));
}
