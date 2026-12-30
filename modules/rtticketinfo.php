<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = $_GET['id'];

if (! $LMS->TicketExists($id)) {
    $SESSION->redirect('?m=rtqueuelist');
}

if (!$LMS->CheckTicketAccess($id, RT_RIGHT_READ)) {
    access_denied();
}

//$SESSION->add_history_entry();

$ticket = $LMS->GetTicketContents($id);


$ticket['relatedtickets'] = $LMS->GetRelatedTickets($id);
$ticket['childtickets'] = $LMS->GetChildTickets($id);

if (!empty($ticket['childtickets'])) {
    $ticket['childtickets'] = array_values(array_filter($ticket['childtickets'], function ($childTicket) use ($LMS) {
        return $LMS->CheckTicketAccess($childTicket['id'], RT_RIGHT_READ);
    }));
}

if (!empty($ticket['relatedtickets'])) {
    $ticket['relatedtickets'] = array_filter($ticket['relatedtickets'], function ($relatedTicket) use ($LMS) {
        return $LMS->CheckTicketAccess($relatedTicket['id'], RT_RIGHT_READ);
    });
}

$ticket = array_merge(
    $ticket,
    $DB->GetRow(
        'SELECT contenttype, body AS message FROM rtmessages
                WHERE ticketid = ?'
        . (ConfigHelper::checkPrivilege('helpdesk_advanced_operation') ? '' : ' AND deleted = 0')
        . ' ORDER BY createtime DESC LIMIT 1',
        array($id)
    ) ?: array()
);

$ticket['uptime'] = uptimef($ticket['resolvetime'] ? $ticket['resolvetime'] - $ticket['createtime'] : time() - $ticket['createtime']);
$aet = ConfigHelper::getConfig('rt.allow_modify_resolved_tickets_newer_than', 86400);

$SMARTY->assign('ticket', $ticket);
$SMARTY->assign('aet', $aet);
$SMARTY->display('rt/rtticketinfoshort.html');
