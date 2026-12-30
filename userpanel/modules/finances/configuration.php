<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Finances'),    // Display name
    'finances',         // Module name - must be the same as directory name
    trans('Show your financial operations'), // Tip
    20,         // Priority
    trans('This module is for showing financial information, printing invoices'),  // Description
    '',
    'lms-ui-icon-money fa-fw'
);
