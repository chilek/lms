<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$msg = intval($_GET['id']);
$maction = ($_GET['maction']);
$ticket = $DB->GetOne('SELECT ticketid FROM rtmessages WHERE id = ?', array($msg));

if (!$LMS->CheckTicketAccess($ticket, RT_RIGHT_DELETE)) {
    $SMARTY->display('noaccess.html');
    $SESSION->close();
    die;
}

if ($maction == 'delete') {
    $del = 1;
    $deltime = time();
    $DB->Execute('UPDATE rtmessages SET deleted=?, deltime=?, deluserid=? WHERE id = ?', array($del, $deltime, Auth::GetCurrentUser(), $msg));
}

$SESSION->redirect('?m=rtticketview&id=' . $ticket);
