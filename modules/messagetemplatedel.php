<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['id'])) {
    $LMS->DeleteMessageTemplates(array(intval($_GET['id'])));
} elseif (isset($_POST['marks'])) {
    $ids = Utils::filterIntegers($_POST['marks']);
    if (!empty($ids)) {
        $LMS->DeleteMessageTemplates($ids);
    }
}

$SESSION->redirect_to_history_entry();
