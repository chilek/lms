<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_network_container($params, $template)
{
    if (empty($params)) {
        $params = array();
    }

    $template->assign('ip', !empty($params['ip'])    ? $params['ip']    : 0);
    $template->assign('mask', !empty($params['mask'])  ? $params['mask']  : 0);
    $template->assign('hosts', !empty($params['hosts']) ? $params['hosts'] : array());

    return $template->fetch('net/network_container.html');
}
