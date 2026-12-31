<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$LMS->InitXajax();
include(MODULES_DIR . DIRECTORY_SEPARATOR . 'eventxajax.inc.php');
include(MODULES_DIR . DIRECTORY_SEPARATOR . 'rtticketxajax.inc.php');

$allow_empty_categories = ConfigHelper::checkConfig('rt.allow_empty_categories', ConfigHelper::checkConfig('phpui.helpdesk_allow_empty_categories'));
$empty_category_warning = ConfigHelper::checkConfig('rt.empty_category_warning', ConfigHelper::checkConfig('phpui.helpdesk_empty_category_warning', true));
$allow_past_events = ConfigHelper::checkConfig('timetable.allow_past_events', ConfigHelper::checkConfig('phpui.timetable_allow_past_events', true));
$distant_event_day_trigger = intval(ConfigHelper::getConfig('timetable.distant_event_day_trigger', ConfigHelper::getConfig('phpui.timetable_distant_event_day_trigger', 0, true), true));
$distant_event_restriction = ConfigHelper::getConfig('timetable.distant_event_restriction', ConfigHelper::getConfig('phpui.timetable_distant_event_restriction', 'none'));
$overlap_warning = ConfigHelper::checkConfig('timetable.event_overlap_warning', ConfigHelper::checkConfig('phpui.event_overlap_warning'));
$new_ticket_notify = ConfigHelper::checkConfig('rt.new_ticket_notify', ConfigHelper::checkConfig('phpui.newticket_notify', true));
$helpdesk_sender_name = ConfigHelper::getConfig('rt.sender_name', ConfigHelper::getConfig('phpui.helpdesk_sender_name'));
$notification_customerinfo = ConfigHelper::checkConfig('rt.notification_customerinfo', ConfigHelper::checkConfig('phpui.helpdesk_customerinfo'));
$notification_mail_body_customerinfo_format = ConfigHelper::getConfig('rt.notification_mail_body_customerinfo_format', ConfigHelper::getConfig('phpui.helpdesk_customerinfo_mail_body'));
$notification_sms_body_customerinfo_format = ConfigHelper::getConfig('rt.notification_sms_body_customerinfo_format', ConfigHelper::getConfig('phpui.helpdesk_customerinfo_sms_body'));
$notification_mail_subject = ConfigHelper::getConfig('rt.notification_mail_subject', ConfigHelper::getConfig('phpui.helpdesk_notification_mail_subject'));
$notification_mail_body = ConfigHelper::getConfig('rt.notification_mail_body', ConfigHelper::getConfig('phpui.helpdesk_notification_mail_body'));
$notification_sms_body = ConfigHelper::getConfig('rt.notification_sms_body', ConfigHelper::getConfig('phpui.helpdesk_notification_sms_body'));
$default_event_ticket_assignment = ConfigHelper::checkConfig('phpui.default_event_ticket_assignment');
$default_queue = ConfigHelper::getConfig('rt.default_queue');
$copy_ticket_summary_to_assigned_event = ConfigHelper::checkConfig('phpui.copy_ticket_summary_to_assigned_event');
$big_networks = ConfigHelper::checkConfig('phpui.big_networks');
$max_userlist_size = ConfigHelper::getConfig('timetable.event_max_userlist_size', ConfigHelper::getConfig('phpui.event_max_userlist_size'));
$now = time();

if (!empty($_GET['ticketid']) && intval($_GET['ticketid'])) {
    $eventticketid = intval($_GET['ticketid']);
    if (!$LMS->CheckTicketAccess($eventticketid, RT_RIGHT_READ)) {
        access_denied();
    }
}

$submittedEvent = $_POST['event'] ?? null;
$quickSchedule = $_POST['quick_schedule'] ?? null;
if ($quickSchedule !== null) {
    if (!in_array($quickSchedule, ['0', '1', '2'], true)
        || empty($eventticketid) || !$LMS->CheckTicketAccess($eventticketid, RT_RIGHT_READ | RT_RIGHT_WRITE, true)) {
        access_denied();
    }

    $sourceTicket = $LMS->GetTicketContents($eventticketid, true);
    if (empty($sourceTicket) || $sourceTicket['state'] == RT_RESOLVED || !empty($sourceTicket['deleted'])) {
        access_denied();
    }

    $owner = (int) $sourceTicket['owner'];
    if (!$owner && ConfigHelper::checkConfig('timetable.event_user_required', ConfigHelper::checkConfig('phpui.event_user_required'))) {
        access_denied();
    }

    $message = $LMS->GetFirstMessage($eventticketid);
    $submittedEvent = [
        'title' => mb_strcut($sourceTicket['subject'], 0, 255),
        'description' => $message['body'] ?? '',
        'userlist' => $owner ? [$owner] : [],
        'note' => '',
        'type' => EVENT_OTHER,
        'custid' => $sourceTicket['customerid'],
        'address_id' => $sourceTicket['address_id'],
        'nodeid' => $sourceTicket['nodeid'],
        'netnodeid' => $sourceTicket['netnodeid'],
        'netdevid' => $sourceTicket['netdevid'],
        'helpdesk' => 'assign',
        'ticketid' => $eventticketid,
        'begin' => (new DateTimeImmutable('today +' . $quickSchedule . ' days'))->format('Y/m/d H:i'),
        'end' => '',
    ];
} elseif (isset($submittedEvent['helpdesk'], $_POST['ticket'])) {
    $ticket = $_POST['ticket'];
}

$userlist = $LMS->GetUserNames();

$search = array();
if (!empty($_GET['netnodeid'])) {
    $netnodeid = intval($_GET['netnodeid']);
    if (!empty($netnodeid)) {
        $SMARTY->assign('netnodeid', $netnodeid);
        $search['netnode'] = $netnodeid;
        $search['short'] = true;
    }
}

$netdevlist = $LMS->GetNetDevList('name,asc', $search);
unset($netdevlist['total'], $netdevlist['order'], $netdevlist['direction']);

if (!empty($_GET['netdevid'])) {
    $netdevid = intval($_GET['netdevid']);
    if (!empty($netdevid)) {
        $SMARTY->assign('netdevid', intval($_GET['netdevid']));
    }
}

$backto = $SESSION->get_history_entry('m=eventlist');
if (preg_match('/m=rtticketview/', $backto)) {
    $backid = '';
} else {
    $backid = $SESSION->get('backid');
}
$backurl = $quickSchedule === null
    ? '?' . $backto . (empty($backid) ? '' : '#' . $backid)
    : '?m=rtticketview&id=' . $eventticketid;
if ($quickSchedule !== null || !isset($submittedEvent)) {
    $SMARTY->assign('backurl', $backurl);
}

if (isset($submittedEvent)) {
    $event = $submittedEvent;

    if (!isset($event['usergroup'])) {
        $event['usergroup'] = -2;
    }
//  $SESSION->save('eventgid', $event['usergroup']);

    if ($event['title'] == '') {
        $error['title'] = trans('Event title is required!');
    } elseif (strlen($event['title']) > 255) {
        $error['title'] = trans('Event title is too long!');
    }

    $date = 0;
    if ($event['begin'] == '') {
        $error['begin'] = trans('You have to specify event day!');
    } else {
        if (isset($event['wholedays'])) {
            $date = date_to_timestamp($event['begin']);
            if (empty($date)) {
                $error['begin'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
            } else {
                $begintime = 0;
            }
        } else {
            $date = datetime_to_timestamp($event['begin'], $midnight = true);
            if (empty($date)) {
                $error['begin'] = trans('Incorrect date format! Enter date in YYYY/MM/DD HH:MM format!');
            } else {
                $begintime = datetime_to_timestamp($event['begin']) - $date;
            }
        }

        if (!empty($date)) {
            if ($quickSchedule !== '0' && !$allow_past_events && $date + $begintime < $now) {
                $error['begin'] = trans('Events which begin in the past are not allowed!');
            }

            if ($distant_event_restriction != 'none' && $distant_event_day_trigger && $date >= $now + $distant_event_day_trigger * 86400) {
                switch ($distant_event_restriction) {
                    case 'error':
                        $error['begin'] = trans('Event too distant in time!');
                        break;
                    case 'warning':
                        if ($quickSchedule === null && !isset($warnings['event-begin-'])) {
                            $warning['event[begin]'] = trans('Event too distant in time!');
                        }
                        break;
                }
            }
        }
    }

    $enddate = 0;
    if ($event['end'] != '') {
        if (isset($event['wholedays'])) {
            $enddate = date_to_timestamp($event['end']);
            if (empty($enddate)) {
                $error['end'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
            } else {
                $endtime = 86400;
            }
        } else {
            $enddate = datetime_to_timestamp($event['end'], $midnight = true);
            if (empty($enddate)) {
                $error['end'] = trans('Incorrect date format! Enter date in YYYY/MM/DD HH:MM format!');
            } else {
                $endtime = datetime_to_timestamp($event['end']) - $enddate;
            }
        }
    } elseif ($date) {
        $enddate = $date;
        if (isset($event['wholedays'])) {
            $endtime = 86400;
        } else {
            $endtime = $begintime;
        }
    }

    if ($enddate && ($date > $enddate || ($date == $enddate && $begintime > $endtime))) {
        $error['end'] = trans('End time must not precede start time!');
    }

    if ($quickSchedule === null && $overlap_warning
        && !$error && empty($event['overlapwarned']) && ($users = $LMS->EventOverlaps(array(
            'date' => $date,
            'begintime' => $begintime,
            'enddate' => $enddate,
            'endtime' => $endtime,
            'users' => $event['userlist'] ?? array(),
        )))) {
        $users_by_id = Utils::array_column($userlist, 'rname', 'id');
        $users = array_map(function ($userid) use ($users_by_id) {
                return $users_by_id[$userid];
        }, $users);
        $error['begin'] = $error['end'] =
            trans(
                'Event is assigned to users which already have assigned an event in the same time: $a!',
                implode(', ', $users)
            );
        $event['overlapwarned'] = 1;
    }

    if (!isset($event['customerid']) && isset($event['custid'])) {
        $event['customerid'] = $event['custid'];
    }

    if (empty($event['custid']) && !empty($event['ticketid']) && $LMS->CheckTicketAccess($event['ticketid'], RT_RIGHT_READ)) {
        $ticketCustomerId = $LMS->getTickets($event['ticketid'])['customerid'];
        if (!empty($ticketCustomerId) && !$LMS->checkUserCustomerPermission($ticketCustomerId)) {
            $event['custid'] = $event['customerid'] = $ticketCustomerId;
            $ticketContents = $LMS->GetTicketContents($event['ticketid'], true);
            if (empty($event['address_id']) && !empty($ticketContents['address_id'])) {
                $event['address_id'] = $ticketContents['address_id'];
            }
            if (empty($event['nodeid']) && !empty($ticketContents['nodeid'])) {
                $event['nodeid'] = $ticketContents['nodeid'];
            }
        }
    }

    $event['private'] = isset($event['private']) ? 1 : 0;

    switch ($event['helpdesk']) {
        case 'new':
            if (!($LMS->GetUserRightsRT(Auth::GetCurrentUser(), $ticket['queue']) & RT_RIGHT_WRITE)) {
                $error['queue'] = trans('You have no privileges to this queue!');
            }

            if (!empty($ticket['parentid']) && !$LMS->CheckTicketAccess($ticket['parentid'], RT_RIGHT_READ)) {
                access_denied();
            }

            foreach (Utils::filterIntegers($ticket['relatedtickets'] ?? []) as $relatedTicketId) {
                if (!$LMS->CheckTicketAccess($relatedTicketId, RT_RIGHT_WRITE)) {
                    access_denied();
                }
            }

            if (empty($ticket['categories']) && (!$allow_empty_categories || (empty($ticket['categorywarn']) && $empty_category_warning))) {
                if ($allow_empty_categories) {
                    $ticket['categorywarn'] = 1;
                    $error['categories'] = trans('Category selection is recommended but not required!');
                } else {
                    $error['categories'] = trans('You have to select category!');
                }
            }

            if (empty($event['description'])) {
                $error['description'] = trans('If ticket is assigned to event being created, empty description is not allowed!');
            }
            break;
        case 'assign':
            if ($quickSchedule !== null) {
                break;
            }
            if (!preg_match('/^[0-9]+$/', $event['ticketid'])) {
                $error['ticketid'] = trans('Ticket identifier invalid format!');
            } elseif (!$LMS->TicketExists($event['ticketid'])) {
                $error['ticketid'] = trans('Nonexistent ticket!');
            } elseif (!($LMS->checkTicketAccess($event['ticketid'], RT_RIGHT_READ))) {
                $error['ticketid'] = trans('Ticket access denied!');
                $event['ticketid'] = null;
            }
            break;
        default:
            $event['ticketid'] = null;
            break;
    }

    if (!empty($event['custid']) && !$LMS->checkUserCustomerPermission($event['custid'])
        && (empty($event['ticketid']) || $LMS->getTickets($event['ticketid'])['customerid'] != $event['custid'])) {
        $error['custid'] = trans('Specified ID is not proper or does not exist!');
        $event['custid'] = $event['customerid'] = null;
    }

    if (($ticket['requestor_userid'] ?? null) == '0') {
        if (empty($ticket['requestor_name']) && empty($ticket['requestor_mail']) && empty($ticket['requestor_phone'])) {
            $error['requestor_name'] = $error['requestor_mail'] = $error['requestor_phone'] =
                trans('At least requestor name, mail or phone should be filled!');
        }
    }

    if (!empty($ticket['deadline'])) {
        $dtime = datetime_to_timestamp($ticket['deadline']);
        if ($dtime < $now) {
            $error['deadline'] = trans('Ticket deadline could not be set in past');
        }
    }

    $hook_data = $LMS->executeHook(
        'eventadd_validation_before_submit',
        array(
            'event' => $event,
            'ticket' => $ticket,
            'error'   => $error,
        )
    );
    $event = $hook_data['event'];
    $ticket = $hook_data['ticket'];
    $error = $hook_data['error'];

    if (!$error && !$warning) {
        $event['address_id'] = !isset($event['address_id']) || $event['address_id'] <= 0 ? null : $event['address_id'];
        $event['nodeid'] = empty($event['nodeid']) ? null : $event['nodeid'];

        switch ($event['helpdesk']) {
            case 'new':
                $ticket['customerid'] = $event['customerid'];
                $ticket['body'] = $event['description'];
                $ticket['subject'] = $event['title'];
                $ticket['address_id'] = $event['address_id'];
                $ticket['nodeid'] = $event['nodeid'];

                if (!empty($ticket['requestor_userid'])) {
                    $ticket['requestor'] = '';
                    $ticket['requestor_mail'] = null;
                    $ticket['requestor_phone'] = null;
                } else {
                    $ticket['requestor_userid'] = null;
                    $ticket['requestor'] = empty($ticket['requestor_name']) ? '' : $ticket['requestor_name'];
                    $ticket['requestor_mail'] = empty($ticket['requestor_mail']) ? null : $ticket['requestor_mail'];
                    $ticket['requestor_phone'] = empty($ticket['requestor_phone']) ? null : $ticket['requestor_phone'];
                }

                if (empty($ticket['deadline'])) {
                    $ticket['deadline'] = null;
                } else {
                    $ticket['deadline'] = $dtime;
                }

                if (!empty($ticket['categories'])) {
                    $ticket['categories'] = array_flip($ticket['categories']);
                }

                $event['ticketid'] = $LMS->TicketAdd($ticket);

                if ($new_ticket_notify) {
                    $user = $LMS->GetUserInfo(Auth::GetCurrentUser());
                    if (!empty($helpdesk_sender_name)) {
                        $mailfname = $helpdesk_sender_name;

                        if ($mailfname == 'queue') {
                            $mailfname = $LMS->GetQueueName($ticket['queue']);
                        } elseif ($mailfname == 'user') {
                            $mailfname = $user['name'];
                        }
                        $mailfname = '"' . $mailfname . '"';
                    } else {
                        $mailfname = '';
                    }

                    $mailfrom = $LMS->DetermineSenderEmail($user['email'], $LMS->GetQueueEmail($ticket['queue']), $ticket['requestor_mail']);

                    $ticketdata = $LMS->GetTicketContents($event['ticketid']);

                    $headers['From'] = $mailfname . ' <' . $mailfrom . '>';
                    $headers['Reply-To'] = $headers['From'];
                    $headers['Message-ID'] = $LMS->GetLastMessageID();

                    $queuedata = $LMS->GetQueue($ticket['queue']);

                    if ($ticket['customerid']) {
                        $info = $LMS->GetCustomer($ticket['customerid'], true);

                        $emails = array_map(
                            function ($contact) {
                                return $contact['fullname'];
                            },
                            array_filter(
                                $LMS->GetCustomerContacts($ticket['customerid'], CONTACT_EMAIL),
                                function ($contact) {
                                    return ($contact['type'] & (CONTACT_HELPDESK_NOTIFICATIONS | CONTACT_DISABLED)) == CONTACT_HELPDESK_NOTIFICATIONS;
                                }
                            )
                        );
                        $phones = array_map(
                            function ($contact) {
                                return $contact['fullname'];
                            },
                            array_filter(
                                $LMS->GetCustomerContacts($ticket['customerid'], CONTACT_LANDLINE | CONTACT_MOBILE),
                                function ($contact) {
                                    return $contact['type'] & CONTACT_HELPDESK_NOTIFICATIONS;
                                }
                            )
                        );

                        if ($notification_customerinfo) {
                            $params = array(
                                'id' => $event['ticketid'],
                                'customerid' => $ticket['customerid'],
                                'customer' => $info,
                                'emails' => $emails,
                                'phones' => $phones,
                            );
                            $mail_customerinfo = $LMS->ReplaceNotificationCustomerSymbols(
                                $notification_mail_body_customerinfo_format,
                                $params
                            );
                            $sms_customerinfo = $LMS->ReplaceNotificationCustomerSymbols(
                                $notification_sms_body_customerinfo_format,
                                $params
                            );
                        }

                        if (isset($event['customernotify']) && !empty($queuedata['newticketsubject']) && !empty($queuedata['newticketbody'])
                            && !empty($emails)) {
                            $custmail_subject = $LMS->replaceCustomerTicketUrl($queuedata['newticketsubject'], $id);
                            $custmail_subject = preg_replace_callback(
                                '/%(\\d*)tid/',
                                function ($m) use ($id) {
                                    return sprintf('%0' . $m[1] . 'd', $id);
                                },
                                $custmail_subject
                            );
                            $custmail_subject = str_replace('%title', $ticket['subject'], $custmail_subject);
                            $custmail_body = $LMS->replaceCustomerTicketUrl($queuedata['newticketbody'], $id);
                            $custmail_body = preg_replace_callback(
                                '/%(\\d*)tid/',
                                function ($m) use ($id) {
                                    return sprintf('%0' . $m[1] . 'd', $id);
                                },
                                $custmail_body
                            );
                            $custmail_body = str_replace('%cid', $ticket['customerid'], $custmail_body);
                            $custmail_body = str_replace('%pin', $info['pin'], $custmail_body);
                            $custmail_body = str_replace('%customername', $info['customername'], $custmail_body);
                            $custmail_body = str_replace('%title', $ticket['subject'], $custmail_body);
                            $custmail_headers = array(
                                'From' => $headers['From'],
                                'Reply-To' => $headers['From'],
                                'Subject' => $custmail_subject,
                            );
                            foreach ($emails as $email) {
                                $custmail_headers['To'] = '<' . $info['email'] . '>';
                                $LMS->SendMail($email, $custmail_headers, $custmail_body);
                            }
                        }
                    } elseif (!empty($requestor) && $notification_customerinfo) {
                        $mail_customerinfo = "\n\n-- \n" . trans('Customer:') . ' ' . $requestor;
                        $sms_customerinfo = "\n" . trans('Customer:') . ' ' . $requestor;
                    }

                    $params = array(
                        'id' => $event['ticketid'],
                        'author' => Auth::GetCurrentUserName(),
                        'queue' => $queuedata['name'],
                        'customerid' => $ticket['customerid'],
                        'status' => $ticketdata['status'],
                        'categories' => $ticketdata['categorynames'],
                        'priority' => isset($ticketdata['priority']) && is_numeric($ticketdata['priority']) ? $RT_PRIORITIES[$ticketdata['priority']] : trans('undefined'),
                        'subject' => $ticket['subject'],
                        'body' => $ticket['body'],
                    );
                    $headers['Subject'] = $LMS->ReplaceNotificationSymbols($notification_mail_subject, $params);
                    $params['customerinfo'] = $mail_customerinfo ?? null;
                    $body = $LMS->ReplaceNotificationSymbols($notification_mail_body, $params);
                    $params['customerinfo'] = $sms_customerinfo ?? null;
                    $sms_body = $LMS->ReplaceNotificationSymbols($notification_sms_body, $params);

                    $LMS->NotifyUsers(array(
                        'queue' => $ticket['queue'],
                        'ticketid' => $event['ticketid'],
                        'verifierid' => $ticket['verifierid'],
                        'mail_headers' => $headers,
                        'mail_body' => $body,
                        'sms_body' => $sms_body,
                    ));
                }
                break;
            case 'none':
                $event['ticketid'] = null;
                break;
        }

        $event['date'] = $date;
        $event['begintime'] = $begintime;
        $event['enddate'] = $enddate;
        $event['endtime'] = $endtime;

        $eventid = $LMS->EventAdd($event);

        $event['id'] = $eventid;

        $hook_data = $LMS->executeHook(
            'eventadd_after_submit',
            array(
                'event' => $event,
                'ticket' => $ticket,
            )
        );
        $event = $hook_data['event'];
        $ticket = $hook_data['ticket'];

        if (!isset($event['reuse'])) {
            $SESSION->redirect($backurl);
        }

        unset($event['title'], $event['description'], $event['categories']);
    } elseif ($quickSchedule !== null) {
        $messages = $error ?: $warning;
        access_denied(reset($messages));
    } else {
        if (!empty($event['ticketid'])) {
            $event['ticket'] = $LMS->getTickets($event['ticketid']);
        }
        if (!empty($ticket['relatedtickets'])) {
            $ticket['relatedtickets'] = $LMS->getTickets($ticket['relatedtickets']);
        }
        if (!empty($ticket['parentid'])) {
            $ticket['parent'] = $LMS->getTickets($ticket['parentid']);
        }
        $SMARTY->assign('ticket', $ticket);
    }
} else {
    if (isset($_GET['id']) && intval($_GET['id'])) {
        // new event initialization during existing event clone
        if (!$LMS->checkUserEventPermission($_GET['id'])) {
            access_denied();
        }
        $event = $LMS->GetEvent($_GET['id']);
        if (!empty($event['userlist'])) {
            $event['userlist'] = array_keys($event['userlist']);
        }
        if (!empty($event['ticketid']) && $LMS->CheckTicketAccess($event['ticketid'], RT_RIGHT_READ)) {
            $event['helpdesk'] = 'assign';
            $eventticketid = $event['ticketid'];
        }
        if (!empty($event['customerid']) && !$LMS->checkUserCustomerPermission($event['customerid'])) {
            $event['customerid'] = null;
        }

        if (empty($event['enddate'])) {
            $event['enddate'] = $event['date'];
        }
        $event['begin'] = date('Y/m/d H:i', $event['date'] + $event['begintime']);
        $event['end'] = date('Y/m/d H:i', $event['enddate'] + ($event['endtime'] == 86400 ? 0 : $event['endtime']));
    } else {
        $event['overlapwarned'] = 0;
        $event['wholedays'] = false;
        $event['date'] = $event['date'] ?? $SESSION->get('edate');
        $event['divisionid'] = $divisionid;

        if (isset($eventticketid)) {
            $event['helpdesk'] = 'assign';
        }
    }
    if (!isset($eventticketid)) {
        $event['helpdesk'] = empty($_GET['id']) ? ($default_event_ticket_assignment ? 'new' : 'none') : 'none';
    }
}

if (!empty($ticket['netnodeid'])) {
    $search = array('netnode' => $ticket['netnodeid']);
} else {
    $search = array();
}

$invprojectlist = $LMS->GetProjects();

$categories = $LMS->GetUserCategories(Auth::GetCurrentUser());
if (empty($categories)) {
    $categories = array();
}
$queuelist = $LMS->GetQueueList(array('stats' => false));

$queue = null;
if (isset($submittedEvent)) {
    $queue = $ticket['queue'] ?? null;
    foreach ($categories as &$category) {
        $category['checked'] = isset($ticket['categories'][$category['id']]) || count($categories) == 1;
    }
    unset($category);

    if (isset($event['customernotify'])) {
        $ticket['customernotify'] = 1;
    }
} else {
    if (isset($eventticketid)) {
        $ticket = $LMS->GetTicketContents($eventticketid);
        $event['address_id'] = $ticket['address_id'];
        $event['nodeid'] = $ticket['nodeid'];
    } else {
        $ticket = array();
    }

    if (!empty($queuelist)) {
        $queue = $default_queue;
        if (!empty($queue) && preg_match('/^[0-9]+$/', $queue)) {
            if (!$LMS->QueueExists($queue)) {
                $queue = 0;
            }
        } else {
            $queue = $LMS->GetQueueIdByName($queue);
        }
        if ($queue) {
            foreach ($queuelist as $firstqueue) {
                if ($firstqueue['id'] == $queue) {
                    break;
                }
                $firstqueue = null;
            }
            if (!isset($firstqueue)) {
                $queue = 0;
            }
        }
        if (!$queue) {
            $firstqueue = reset($queuelist);
            $queue = $firstqueue['id'];
        }
        if ($firstqueue['newticketsubject'] && $firstqueue['newticketbody']) {
            $ticket['customernotify'] = 1;
        }

        $queuecategories = $LMS->GetQueueCategories($queue);
        foreach ($categories as &$category) {
            if (isset($queuecategories[$category['id']]) || count($categories) == 1) {
                $category['checked'] = 1;
            }
        }
        unset($category);
    }
}

if (isset($eventticketid) && empty($_GET['id'])) {
    $event['ticketid'] = $eventticketid;
    $event['ticket'] = $LMS->getTickets($eventticketid);
    $event['customerid'] = $event['ticket']['customerid'];
    $event['customername'] = $event['ticket']['customername'] ?? '';
    if ($copy_ticket_summary_to_assigned_event) {
        $event['title'] = $event['ticket']['name'];
        $message = $LMS->GetFirstMessage($event['ticketid']);
        $event['description'] = $message['body'];
    }
}

if (isset($_GET['customerid']) && $LMS->checkUserCustomerPermission(intval($_GET['customerid']))) {
    $event['customerid'] = intval($_GET['customerid']);
}
$customerAccessible = empty($event['customerid']) || $LMS->checkUserCustomerPermission($event['customerid']);
$SMARTY->assign('customerAccessible', $customerAccessible);

if (!empty($event['customerid']) && $customerAccessible) {
    $event['customername'] = $LMS->GetCustomerName($event['customerid']);
    $addresses = $LMS->getCustomerAddresses($event['customerid']);
    $address_id = $LMS->determineDefaultCustomerAddress($addresses);
    if (isset($event['address_id']) && intval($event['address_id']) > 0) {
        $nodes = $LMS->GetNodeLocations($event['customerid'], $event['address_id']);
    } else {
        $nodes = $LMS->GetNodeLocations($event['customerid'], $address_id);
    }
    $SMARTY->assign('addresses', $addresses);
    $SMARTY->assign('nodes', $nodes);
}

if (isset($_GET['day']) && isset($_GET['month']) && isset($_GET['year'])) {
    $event['begin'] = date('Y/m/d H:i', mktime(0, 0, 0, $_GET['month'], $_GET['day'], $_GET['year']));
}

$layout['pagetitle'] = trans('New Event');

$usergroups = $LMS->UsergroupGetList();
unset($usergroups['total'], $usergroups['totalcount']);

if (!isset($event['usergroup'])) {
    $event['usergroup'] = -2;
}
//$SESSION->restore('eventgid', $event['usergroup']);

if (!$big_networks) {
    $SMARTY->assign('customerlist', $LMS->GetAllCustomerNames());
}

$SMARTY->assign(
    array(
        'xajax' => $LMS->RunXajax(),
        'netnodelist' => $LMS->GetNetNodes(),
        'netdevlist' => $netdevlist,
        'queue' => $queue,
        'max_userlist_size' => $max_userlist_size,
        'userlist' => $userlist,
        'usergroups' => $usergroups,
        'error' => $error,
        'event' => $event,
        'queuelist' => $queuelist,
        'categories' => $categories,
        'invprojectlist' => $invprojectlist,
        'divisions' => $LMS->GetDivisions(array('userid' => Auth::GetCurrentUser())),
    )
);

$SMARTY->display('event/eventmodify.html');
