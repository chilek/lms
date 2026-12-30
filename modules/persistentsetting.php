<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!empty($_POST)) {
    foreach ($_POST as $variable => $value) {
        $SESSION->save_persistent_setting($variable, $value);
    }
}

header('Content-type: application/json');
print '[]';
