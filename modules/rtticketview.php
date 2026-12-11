<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

if (! $LMS->TicketExists($_GET['id'])) {
    $SESSION->redirect('?m=rtqueuelist');
} else {
    $id = intval($_GET['id']);
}

if (!$LMS->CheckTicketAccess($id, RT_RIGHT_READ)) {
    access_denied();
}

$show_stats = ConfigHelper::checkConfig('rt.show_stats', ConfigHelper::checkConfig('phpui.helpdesk_stats'));
$helpdesk_advanced_operations = ConfigHelper::checkPrivilege('helpdesk_advanced_operation');
$notification_customerinfo = ConfigHelper::checkConfig('rt.notification_customerinfo', ConfigHelper::checkConfig('phpui.helpdesk_customerinfo'));
$aet = ConfigHelper::getConfig('rt.allow_modify_resolved_tickets_newer_than', 86400);

$ticket = $LMS->GetTicketContents($id);
if (empty($ticket)) {
    access_denied('Ticket is unavailable!');
}
$LMS->getTicketImageGalleries($ticket);

if (isset($_GET['ajax']) && isset($_GET['op'])) {
    header('Content-Type: application/json');
    if ($_GET['op'] == 'get-image-gallery') {
        echo json_encode($ticket['images']);
    } else {
        echo '[]';
    }
    die;
}

$ticket['childtickets'] = $LMS->GetChildTickets($id);

if (!empty($ticket['childtickets'])) {
    $childticketscontent = $LMS->GetQueueContents(array('parentids' => $id, 'count' => false, 'rights' => true, 'short' => true));
}

if (!empty($ticket['relatedtickets'])) {
    foreach ($ticket['relatedtickets'] as $rticket) {
        if ($LMS->CheckTicketAccess($rticket['id'], RT_RIGHT_READ)) {
            $relatedticketscontent[] = $LMS->GetTicketContents($rticket['id']);
        }
    }
}

if (!empty($ticket['parentid'])) {
    $parentticket = true;
    if ($LMS->CheckTicketAccess($ticket['parentid'], RT_RIGHT_READ)) {
        $parentticketcontent[] = $LMS->GetTicketContents($ticket['parentid']);
    }
}

$categories = $LMS->GetUserCategories(Auth::GetCurrentUser());
if (empty($categories)) {
    $categories = array();
}

if ($ticket['deluserid']) {
    $ticket['delusername'] = $LMS->GetUserName($ticket['deluserid']);
}

if ($ticket['customerid'] && $show_stats) {
    $yearago = mktime(0, 0, 0, date('n'), date('j'), date('Y')-1);
    //$del = 0;
    $stats = $DB->GetAllByKey('SELECT COUNT(*) AS num, cause FROM rttickets
				WHERE 1=1'
                . ($helpdesk_advanced_operations ? '' : ' AND rttickets.deleted = 0')
                . ' AND customerid = ? AND createtime >= ?'
                . ' GROUP BY cause', 'cause', array($ticket['customerid'], $yearago));

    $SMARTY->assign('stats', $stats);
}

if ($ticket['customerid'] && $notification_customerinfo) {
    $customer = $LMS->GetCustomer($ticket['customerid'], true);
    $customer['groups'] = $LMS->CustomergroupGetForCustomer($ticket['customerid']);

    if (!empty($customer['contacts'])) {
        $customer['phone'] = $customer['contacts'][0]['phone'];
    }

    $customernodes = $LMS->GetCustomerNodes($ticket['customerid']);
    $allnodegroups = $LMS->GetNodeGroupNames();

    $SMARTY->assign('customerinfo', $customer);
    $SMARTY->assign('customernodes', $customernodes);
    $SMARTY->assign('allnodegroups', $allnodegroups);
}

$iteration = $LMS->GetQueueContents(array('ids' => $ticket['queueid'], 'order' => 'createtime,desc',
    'state' => -1));

if (!empty($iteration['total'])) {
    foreach ($iteration as $idx => $element) {
        if (isset($element['id']) && intval($element['id']) == intval($_GET['id'])) {
            $next_ticketid = isset($iteration[$idx + 1]) ? $iteration[$idx + 1]['id'] : 0;
            $prev_ticketid = isset($iteration[$idx - 1]) ? $iteration[$idx - 1]['id'] : 0;
            break;
        }
    }
    $ticket['next_ticketid'] = $next_ticketid ?? null;
    $ticket['prev_ticketid'] = $prev_ticketid ?? null;
}

foreach ($categories as $category) {
    $category['checked'] = isset($ticket['categories'][$category['id']]);
    $ncategories[] = $category;
}
$categories = $ncategories;
$assignedevents = $LMS->GetEventsByTicketId($id);

$can_plan_event = $access->checkRights('eventadd', $rights);
$quick_schedule_days = [];
if ($can_plan_event && $ticket['state'] != RT_RESOLVED && empty($ticket['deleted'])
    && $LMS->CheckTicketAccess($id, RT_RIGHT_WRITE)
    && (!empty($ticket['owner']) || !ConfigHelper::checkConfig('timetable.event_user_required', ConfigHelper::checkConfig('phpui.event_user_required')))) {
    $today = new DateTimeImmutable('today');
    foreach (['Today', 'Tomorrow', '+2 days'] as $offset => $label) {
        $day = $today->modify('+' . $offset . ' days')->getTimestamp();
        foreach ($assignedevents ?? [] as $event) {
            if ($event['date'] <= $day
                && ($event['date'] == $day || $event['enddate'] > $day || ($event['enddate'] == $day && $event['endtime'] > 0))) {
                continue 2;
            }
        }
        $quick_schedule_days[$offset] = $label;
    }
}

$LMS->MarkTicketAsRead($id);

$layout['pagetitle'] = trans('Ticket Review: $a', sprintf("%06d", $ticket['ticketid']));

$SESSION->add_history_entry();

if (isset($_GET['highlight']) && is_array($_GET['highlight'])
    && is_string($_GET['highlight']['pattern'] ?? null) && $_GET['highlight']['pattern'] !== '') {
    $highlight = $_GET['highlight'];
    if (isset($highlight['regexp'])) {
        $pattern = str_replace(array("\0", "\x01"), '', $highlight['pattern']);
        if ($pattern !== '' && strlen($pattern) <= 256) {
            $previousBacktrackLimit = ini_get('pcre.backtrack_limit');
            ini_set('pcre.backtrack_limit', '10000');
            foreach ($ticket['messages'] as &$message) {
                $highlightedBody = preg_replace(
                    "\x01(" . $pattern . ")\x01i",
                    '[matched-text]$1[/matched-text]',
                    $message['body']
                );
                if (is_string($highlightedBody)) {
                    $message['body'] = $highlightedBody;
                }
            }
            if ($previousBacktrackLimit !== false) {
                ini_set('pcre.backtrack_limit', $previousBacktrackLimit);
            }
        }
    } else {
        foreach ($ticket['messages'] as &$message) {
            $offset = 0;
            while (($pos = mb_stripos($message['body'], $highlight['pattern'], $offset)) !== false) {
                $message['body'] = mb_substr($message['body'], 0, $pos)
                . '[matched-text]' . mb_substr($message['body'], $pos, mb_strlen($highlight['pattern']))
                . '[/matched-text]' . mb_substr($message['body'], $pos + mb_strlen($highlight['pattern']));
                $offset = $pos + strlen('[matched-text][/matched-text]') + mb_strlen($highlight['pattern']) + 1;
            }
        }
    }
        unset($message);
}

$LMS->InitXajax();

$hook_data = $LMS->executeHook(
    'rtticketview_before_display',
    array(
        'ticket' => $ticket,
        'smarty' => $SMARTY,
    )
);
$ticket = $hook_data['ticket'];

$SMARTY->assign(
    array(
        'xajax' => $LMS->RunXajax(),
        'aet' => $aet,
        'ticket' => $ticket,
        'relatedticketscontent' => $relatedticketscontent ?? null,
        'childticketscontent' => $childticketscontent ?? null,
        'parentticketcontent' => $parentticketcontent ?? null,
        'categories' => $categories,
        'assignedevents' => $assignedevents,
        'can_plan_event' => $can_plan_event,
        'quick_schedule_days' => $quick_schedule_days,
        'rtticketview_sortable_order' => $SESSION->get_persistent_setting('rtticketview-sortable-order'),
        'favorite_queues' => $LMS->GetFavoriteQueues(),
    )
);

$SMARTY->display('rt/rtticketview.html');
