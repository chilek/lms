<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (is_array($_GET['id'])) {
    $tickets = $_GET['id'];
} else {
    $tickets = array($_GET['id']);
}
$tickets = Utils::filterIntegers($tickets);
if (empty($tickets)) {
    die;
}

foreach ($tickets as $ticket) {
    if (!($LMS->CheckTicketAccess($ticket, RT_RIGHT_DELETE))) {
        access_denied();
    }
}

switch ($_GET['taction']) {
    case 'delete':
        // We use incomplete cascade delete. This means that we delete only messages tah weren't deleted before ticket delete operation.
        $DB->BeginTrans();

        foreach ($tickets as $ticket) {
            $LMS->deleteTicket($ticket, false);
        }

        $DB->CommitTrans();
        break;
    case 'delperm':
        if (!ConfigHelper::checkPrivilege('helpdesk_advanced_operation')) {
            access_denied();
        }

        $DB->BeginTrans();

        foreach ($tickets as $ticket) {
            $LMS->deleteTicket($ticket);
        }

        $DB->CommitTrans();
        break;
}

$SESSION->redirect(
    '?m=rtqueueview'
        . ($SESSION->is_set('backid') ? '#' . $SESSION->get('backid') : '')
);
