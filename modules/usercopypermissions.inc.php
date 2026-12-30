<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$user_copy_permissions = array(
    0 => array(
        'name' => 'helpdesk-queues',
        'label' => trans("helpdesk queues"),
    ),
    1 => array(
        'name' => 'helpdesk-categories',
        'label' => trans("helpdesk categories"),
    ),
    2 => array(
        'name' => 'documents',
        'label' => trans("documents"),
    ),
    3 => array(
        'name' => 'cash-registries',
        'label' => trans("cash registries"),
    ),
    4 => array(
        'name' => 'promotion-tariffs',
        'label' => trans("promotion tariffs"),
    ),
);

$hook_data = $LMS->executeHook(
    'user_copy_permissions_prepare',
    array(
        'user_copy_permissions' => $user_copy_permissions,
    )
);
$user_copy_permissions = $hook_data['user_copy_permissions'];

$SMARTY->assign('user_copy_permissions', $user_copy_permissions);
