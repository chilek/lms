<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Logout'),  // Display name
    'logout',       // Module name - must be the same as directory name
    trans('Allows you to logout'), // Tip
    100,            // Priority
    trans('This module allows your customers to logout'),    // Description
    '',
    'lms-ui-icon-logout fa-fw'
);
