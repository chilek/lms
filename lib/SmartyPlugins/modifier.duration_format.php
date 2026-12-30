<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_modifier_duration_format($sec)
{
    $d = floor($sec / 86400);
    $h = floor(($sec - $d * 86400) / 3600);
    $m = floor(($sec - $d * 86400 - $h * 3600) / 60);
    $s = floor($sec - $d * 86400 - $h * 3600 - $m * 60);
    if ($sec < 60) {
        return sprintf("%02ds", $s);
    } elseif (empty($d)) {
        return sprintf("%02d:%02d:%02d", $h, $m, $s);
    } else {
        return sprintf("%dd %02d:%02d:%02d", $d, $h, $m, $s);
    }
}
