<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Modules'), // Display name
    'modules',      // Module name - must be the same as directory name
    trans('Show information about modules'), // Tip
    98,         // Priority
    trans('This module is for showing information about modules'),  // Description
    '',
    'lms-ui-icon-configuration fa-fw'
);
