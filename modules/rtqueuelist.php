<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['deleted'])) {
    $filter['deleted'] = $_POST['deleted'];
} elseif (!isset($filter['deleted'])) {
    $filter['deleted'] = true;
}

if (isset($_POST['deleted_tickets'])) {
    $filter['deleted_tickets'] = $_POST['deleted_tickets'];
} elseif (!isset($filter['deleted_tickets'])) {
    $filter['deleted_tickets'] = true;
}

$SESSION->saveFilter($filter);

$filter['stats'] = true;
$filter['only_accessible'] = false;
$queues = $LMS->GetQueueList($filter);

$layout['pagetitle'] = trans('Queues List');

$SESSION->add_history_entry();

$SESSION->remove('backid');

$SMARTY->assign('filter', $filter);
$SMARTY->assign('queues', $queues);
$SMARTY->assign('error', $error);
$SMARTY->display('rt/rtqueuelist.html');
