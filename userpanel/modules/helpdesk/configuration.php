<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Helpdesk'),    // Display name
    'helpdesk',     // Module name - must be the same as directory name
    trans('Allows you to contact with network administrator'), // Tip
    70,         // Priority
    trans('This module allows your customers to contact with you'), // Description
    '', //Submenu
    'lms-ui-icon-helpdesk fa-fw' //icon
);
