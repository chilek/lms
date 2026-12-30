<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

header('Content-Type: application/json');

if (!isset($_POST)) {
    die('[]');
}

$result = array();
foreach ($_POST as $key => $value) {
    if (preg_match('/^#hostname-[0-9]+$/', $key) && check_ip($value)) {
        if (isset($_GET['type']) && $_GET['type'] == 'revdns') {
            $outvalue = gethostbyaddr($value);
            if ($outvalue == $value) {
                $result[$key] = '-';
            } else {
                $result[$key] = $outvalue;
            }
        }
    }
}

die(json_encode($result));
