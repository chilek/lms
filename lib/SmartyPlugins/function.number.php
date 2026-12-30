<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_number($params, $template)
{
    $result = docnumber(array(
        'number' => $params['number'],
        'template' => $params['template'],
        'cdate' => $params['time'],
        'customerid' => $params['customerid'] ?? null,
    ));
    if (isset($params['assign'])) {
        $template->assign($params['assign'], $result);
    } else {
        return $result;
    }
}
