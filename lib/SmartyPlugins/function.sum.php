<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_sum($params, $template)
{
    $array = $params['array'];
    $format = ($params['string_format'] ?? '%d');
    $default = ($params['default'] ?? 0);
    $result = 0;

    $alreadyAssocArray = false;

    if ($array) {
        foreach ($array as $row) {
            if (is_array($row)) {
                if (isset($params['column'], $row[$params['column']])) {
                    $result += $row[$params['column']];
                    $alreadyAssocArray = true;
                }
            } elseif (!$alreadyAssocArray) {
                $result += floatval($row);
            }
        }
    }

    $result = $result ?? $default;

    if (isset($params['assign'])) {
        $template->assign($params['assign'], $result);
    } else {
        return sprintf($format, $result);
    }
}
