<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (empty($_GET['id']) || !intval($_GET['id'])) {
    $SESSION->redirect('?m=eventlist');
}

if (!$LMS->checkUserEventPermission($_GET['id'])) {
    access_denied();
}

$event = $LMS->GetEvent($_GET['id']);
if (empty($event)) {
    $SESSION->redirect('?m=eventlist');
}

$layout['pagetitle'] = trans('Event Info');

$SESSION->add_history_entry();

$SMARTY->assign('event', $event);

$SMARTY->display('event/eventinfo.html');
