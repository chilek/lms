<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Phone'),                                          // Display name
    'voip',                                                  // Module name - must be the same as directory name
    trans('View phone billings and listen recorded calls.'), // Tip
    60,                                                      // Priority
    trans('This module shows billing list.'),       // Description
    '', //Submenu
    'lms-ui-icon-phone fa-fw' //icon
);
