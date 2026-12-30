<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->checkUserEventPermission(intval($_GET['id']))) {
    access_denied();
}

$event = $LMS->GetEvent($_GET['id']);

$event['date'] = sprintf('%04d/%02d/%02d', date('Y', $event['date']), date('n', $event['date']), date('j', $event['date']));

$backto = $SESSION->get_history_entry('m=eventlist');
$backid = $SESSION->get('backid');
$backurl = '?' . $backto . (empty($backid) ? '' : '#' . $backid);

if (isset($_POST['event'])) {
    $event = $_POST['event'];
    $event['id'] = $_GET['id'];
    $DB->Execute('UPDATE events SET note=? WHERE id=?', array($event['note'], $event['id']));
    $SESSION->remove_history_entry();
    $SESSION->redirect($backurl);
}

$SMARTY->assign('backurl', $backurl);

$layout['pagetitle'] = trans('Add Note');

$SESSION->add_history_entry();
$SMARTY->assign('event', $event);
$SMARTY->display('event/eventnote.html');
