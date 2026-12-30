<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */
$maction = $_GET['maction'] ?? null;
$taction = $_GET['taction'] ?? null;
$qaction = $_GET['qaction'] ?? null;
$id = intval($_GET['id']);

$rt_dir = ConfigHelper::getConfig('rt.mail_dir', STORAGE_DIR . DIRECTORY_SEPARATOR . 'rt');

if ($maction == 'delperm') {
    $ticket = $DB->GetOne('SELECT ticketid FROM rtmessages WHERE id = ?', array($id));

    if (!$LMS->CheckTicketAccess($ticket, RT_RIGHT_DELETE)) {
        access_denied();
    }

    if ($DB->GetOne('SELECT MIN(id) FROM rtmessages WHERE ticketid = ?', array($ticket)) != $id) {
        if (!empty($rt_dir)) {
            rrmdir($rt_dir . DIRECTORY_SEPARATOR . sprintf('%06d' . DIRECTORY_SEPARATOR . '%06d', $ticket, $id));
        }

        $DB->Execute('DELETE FROM rtmessages WHERE id = ?', array($id));
    }

    $SESSION->redirect('?m=rtticketview&id=' . $ticket);
}

if ($taction == 'delperm') {
    if (!$LMS->CheckTicketAccess($id, RT_RIGHT_DELETE)) {
        access_denied();
    }

    $DB->BeginTrans();

    $LMS->deleteTicket($id);

    $DB->CommitTrans();

    $SESSION->redirect('?m=rtqueueview'
        . ($SESSION->is_set('backid') ? '#' . $SESSION->get('backid') : ''));
}

if ($qaction == 'delperm') {
    $ticket = $DB->GetOne('SELECT id FROM rttickets WHERE queueid = ?', array($id));

    if (!ConfigHelper::checkPrivilege('full_access') && !$LMS->GetUserRightsRT(Auth::GetCurrentUser(), $id)) {
        access_denied();
    }

    if (!empty($rt_dir)) {
        // remove attachment files
        if ($tickets = $DB->GetCol('SELECT id FROM rttickets WHERE queueid = ?', array($id))) {
            foreach ($tickets as $ticket) {
                rrmdir($rt_dir . DIRECTORY_SEPARATOR . sprintf('%06d', $ticket));
            }
        }
    }

    $DB->Execute('DELETE FROM rtqueues WHERE id = ?', array($id));

    $SESSION->redirect('?m=rtqueuelist');
}
