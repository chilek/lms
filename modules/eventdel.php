<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if (!$LMS->checkUserEventPermission($id)) {
        access_denied();
    }

    $LMS->executeHook(
        'eventdel_before_submit',
        array(
            'id' => $id
        )
    );
    $LMS->EventDelete($id);
}

$backto = $SESSION->remove_history_entry();
$backid = $SESSION->get('backid');
$SESSION->redirect('?' . $backto . (empty($backid) ? '' : '#' . $backid));
