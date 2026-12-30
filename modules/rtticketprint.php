<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (! $LMS->TicketExists($_GET['id'])) {
    $SESSION->redirect('?m=rtqueuelist');
}

if (!$LMS->CheckTicketAccess($_GET['id'], RT_RIGHT_READ)) {
    access_denied();
}

$LMS->MarkTicketAsRead($_GET['id']);

$ticket = $LMS->GetTicketContents($_GET['id']);

if ($ticket['customerid']
    && ConfigHelper::checkConfig(
        'rt.show_stats',
        ConfigHelper::checkConfig('phpui.helpdesk_stats')
    )
) {
    $yearago = mktime(0, 0, 0, date('n'), date('j'), date('Y')-1);
    $stats = $DB->GetAllByKey('SELECT COUNT(*) AS num, cause FROM rttickets
		WHERE customerid = ? AND createtime >= ?
		GROUP BY cause', 'cause', array($ticket['customerid'], $yearago));

    $SMARTY->assign('stats', $stats);
}

if ($ticket['customerid'] && $LMS->checkUserCustomerPermission($ticket['customerid'])) {
    $SMARTY->assign('customerinfo', $LMS->GetCustomer($ticket['customerid']));
    $SMARTY->assign('customernodes', $LMS->GetCustomerNodes($ticket['customerid']));
}

$layout['pagetitle'] = trans('Ticket No. $a', sprintf("%06d", $ticket['ticketid']));

$SESSION->add_history_entry();

$SMARTY->assign('ticket', $ticket);
$SMARTY->assign('messages', isset($_GET['messages']) ? 1 : 0);
$SMARTY->assign('notes', isset($_GET['notes']) ? 1 : 0);
$SMARTY->assign('history', isset($_GET['history']) ? 1 : 0);
$SMARTY->display('rt/' . ConfigHelper::getConfig('rt.ticket_template_file', ConfigHelper::getConfig('phpui.ticket_template_file')));
