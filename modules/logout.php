<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if ($_GET['is_sure'] == '1') {
    $AUTH->LogOut();
    header('Location: ?');
    die;
} else {
    $SESSION->redirect('?m=' . $SESSION->get('lastmodule'));
}
