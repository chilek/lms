<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$LMS->UserExists($id)) {
    $SESSION->redirect('?m=userlist');
}

$AUTH->SwitchUser($_GET['id']);

$SESSION->redirect('?m=userlist');
