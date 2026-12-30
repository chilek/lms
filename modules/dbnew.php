<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

set_time_limit(0);

$gz = isset($_GET['gz']);
$stats = isset($_GET['stats']);

$LMS->DatabaseCreate($gz, $stats);

$SESSION->redirect('?m=dblist');
