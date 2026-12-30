<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['division_context'])) {
        $SESSION->save_persistent_setting('division_context', $_POST['division_context']);
        $SESSION->save('division_context', $_POST['division_context'], true);
}

header('Content-type: application/json');
print '[]';
