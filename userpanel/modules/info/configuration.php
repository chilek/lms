<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Info'),    // Display name
    'info',         // Module name - must be the same as directory name
    trans('Show basic information about you'), // Tip
    10,         // Priority
    trans('This module is for showing basic information about current logged customer'),   // Description
    array(      // Array of submenus in LMS
        'changeaffirmation' => array(
            'name' => trans('Changes affirmation'),
            'link' => '?m=userpanel&module=info&f=changes',
            'tip' => trans('Customers\' changes in info module'),
            'prio' => 30,
        ),
    ),
    'lms-ui-icon-documentation fa-fw'
);
