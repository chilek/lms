<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Stats'),   // Display name
    'stats',        // Module name - must be the same as directory name
    trans('Show bandwidth utilization stats'), // Tip
    50,         // Priority
    trans('This module is for showing bandwidth utilization stats'), // Description
    '',
    'lms-ui-icon-stats fa-fw'
);
