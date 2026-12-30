<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Help'),    // Display name
    'help',         // Module name - must be the same as directory name
    trans('Runs problems solving center'), // Tip
    5,          // Priority
    trans('This module shows problems solving center'), // Description
    '',
    'lms-ui-icon-help fa-fw'
);
