<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (! $LMS->QueueExists($_GET['id'])) {
    $SESSION->redirect('?m=rtqueuelist');
}

$queue = $LMS->GetQueue($_GET['id']);

$layout['pagetitle'] = trans('Queue Info: $a', htmlspecialchars($queue['name']));

$SESSION->add_history_entry();

$SMARTY->assign('queue', $queue);
$SMARTY->display('rt/rtqueueinfo.html');
