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

function RTSearch($search, $order = 'createtime,desc')
{
    global $LMS;
    $DB = LMSDB::getInstance();

    if (!$order) {
        $order = 'createtime,desc';
    }

    $o = explode(',', $order);
    $order = $o[0];

    (isset($o[1]) && $o[1] == 'desc') ? $direction = 'desc' : $direction = 'asc';

    switch ($order) {
        case 'ticketid':
            $sqlord = ' ORDER BY t.id';
            break;
        case 'subject':
            $sqlord = ' ORDER BY t.subject';
            break;
        case 'requestor':
            $sqlord = ' ORDER BY requestor';
            break;
        case 'owner':
            $sqlord = ' ORDER BY ownername';
            break;
        case 'lastmodified':
            $sqlord = ' ORDER BY lastmodified';
            break;
        case 'priority':
            $sqlord = ' ORDER BY priority';
            break;
        case 'service':
                $sqlord = ' ORDER BY t.service';
            break;
        case 'type':
                $sqlord = ' ORDER BY t.type';
            break;
        default:
            $sqlord = ' ORDER BY t.createtime';
            break;
    }

    $join = array();

    $op = !empty($search['operator']) && $search['operator'] == 'OR' ? $op = ' OR ' : $op = ' AND ';

    $where = $where_AND = array();

    $userid = Auth::GetCurrentUser();
    $user_permission_checks = ConfigHelper::checkConfig('rt.additional_user_permission_checks', ConfigHelper::checkConfig('phpui.helpdesk_additional_user_permission_checks'));
    $allow_empty_categories = ConfigHelper::checkConfig('rt.allow_empty_categories', ConfigHelper::checkConfig('phpui.helpdesk_allow_empty_categories'));
    $where_AND[] = '(t.queueid IN (
            SELECT r.queueid FROM rtrights r
            WHERE r.userid = ' . $userid . ' AND (r.rights & ' . RT_RIGHT_READ . ') > 0
        )' . ($user_permission_checks ? ' OR t.owner = ' . $userid . ' OR t.verifierid = ' . $userid : '') . ')';
    $where_AND[] = '(EXISTS (
            SELECT 1 FROM rtticketcategories tc_acl
            JOIN rtcategoryusers cu ON cu.categoryid = tc_acl.categoryid AND cu.userid = ' . $userid . '
            WHERE tc_acl.ticketid = t.id
        )' . ($allow_empty_categories ? ' OR NOT EXISTS (
            SELECT 1 FROM rtticketcategories tc_empty
            WHERE tc_empty.ticketid = t.id
        )' : '') . ')';

    if (!empty($search['owner']) && intval($search['owner'])) {
        $where[] = 'owner = ' . intval($search['owner']);
    }
    if (!empty($search['custid'])) {
        if (!$LMS->checkUserCustomerPermission(intval($search['custid']))) {
            $search['custid'] = 0;
            $where[] = '1 = 0';
        } else {
            $where[] = 't.customerid = ' . intval($search['custid']);
        }
    }
    if (!empty($search['subject'])) {
        $where[] = 't.subject ?LIKE? ' . $DB->Escape('%' . $search['subject'] . '%');
    }
    if (isset($search['body']) && !empty($search['body']['pattern'])) {
        $join[] = ($op == ' OR ' ? 'LEFT ' : '') . 'JOIN (SELECT ticketid,
			MIN(id) AS messageid FROM rtmessages WHERE type <= ' . RTMESSAGE_NOTE
            . ' AND ' . (isset($search['body']['regexp']) ? $DB->RegExp('body', $search['body']['pattern'])
                : 'body ?LIKE? ' . $DB->Escape('%' . $search['body']['pattern'] . '%')) . '
			GROUP BY ticketid) m3 ON m3.ticketid = t.id';
        $where[] = 'm3.messageid IS NOT NULL';
    } else {
        $join[] = 'JOIN (SELECT DISTINCT ticketid, 0 AS messageid FROM rtmessages) m3 ON m3.ticketid = t.id';
    }
    if (isset($search['state']) && strlen($search['state'])) {
        switch ($search['state']) {
            case '-1':
                $where[] = 't.state != ' . RT_RESOLVED;
                break;
            case '-2':
                $where_AND[] = 't.state != ' . RT_RESOLVED;
                break;
            default:
                $where[] = 't.state = ' . intval($search['state']);
                break;
        }
    }

    if (isset($search['source']) && strlen($search['source'])) {
        $where[] = 't.source = ' . intval($search['source']);
    }

    if (!empty($search['priority'])) {
        if ($search['priority'] == '-101') {
            $where[] = 't.priority IS NULL';
        } else {
            $where[] = 'priority = ' . intval($search['priority']);
        }
    }
    if (!empty($search['email'])) {
        $where[] = 'requestor_mail ?LIKE? ' . $DB->Escape('%' . $search['email'] . '%');
    }
    if (!empty($search['phone'])) {
        $where[] = 'requestor_phone ?LIKE? ' . $DB->Escape('%' . $search['phone'] . '%');
    }
    if (!empty($search['uptime'])) {
        $where[] = '(resolvetime-t.createtime > ' . intval($search['uptime'])
            . ' OR (' . time() . '-t.createtime > ' . intval($search['uptime']) . ' AND resolvetime = 0))';
    }
    if (!empty($search['name'])) {
        $where[] = '(UPPER(requestor) ?LIKE? UPPER(' . $DB->Escape('%' . $search['name'] . '%') . ') OR '
            . $DB->Concat('UPPER(c.lastname)', "' '", 'UPPER(c.name)') . ' ?LIKE? UPPER(' . $DB->Escape('%' . $search['name'] . '%') . '))';
    }
    if (!empty($search['queue'])) {
        if (is_array($search['queue'])) {
            $queueids = Utils::filterIntegers($search['queue']);
            if ($queueids) {
                $where_queue = '(t.queueid IN ' . $DB->Escape($queueids);
            } else {
                $where_queue = '(1 = 0';
            }
        } else {
            $where_queue = '(t.queueid = ' . intval($search['queue']);
        }
        $where[] = $where_queue . ($user_permission_checks ? ' OR t.owner = ' . $userid . ' OR t.verifierid = ' . $userid : '') . ')';
    }
    if (!empty($search['catids'])) {
        if (!is_array($search['catids'])) {
            $search['catids'] = array($search['catids']);
        }
        $catids = Utils::filterIntegers($search['catids']);
        if ($catids) {
            $where[] = 'tc.categoryid IN ' . $DB->Escape($catids);
        }
    }

    if (!ConfigHelper::checkPrivilege('helpdesk_advanced_operation')) {
        $where_AND[] = 't.deleted = 0';
    } else {
        if (!empty($search['removed'])) {
            if ($search['removed'] == '-1') {
                $where_AND[] = 't.deleted = 0';
            } else {
                $where_AND[] = 't.deleted = 1';
            }
        }
    }

    if (!empty($search['netnodeid'])) {
        $where[] = 't.netnodeid = ' . intval($search['netnodeid']);
    }

    if (!empty($search['netdevid'])) {
        $where[] = 't.netdevid = ' . intval($search['netdevid']);
    }

    if (!empty($search['verifierid'])) {
        $where[] = 't.verifierid = ' . intval($search['verifierid']);
    }

    if (!empty($search['expired'])) {
        $where[] = 't.deadline < ?NOW?';
    }

    if (!empty($search['service'])) {
            $where[] = 't.service = ' . intval($search['service']);
    }

    if (!empty($search['type'])) {
            $where[] = 't.type = ' . intval($search['type']);
    }

    if (!empty($search['address']) || !empty($search['zip']) || !empty($search['city'])) {
        $where[] = '('
            . (empty($search['address']) ? '1=1' : 'UPPER(va.address) ?LIKE? UPPER(' . $DB->Escape('%' . $search['address'] . '%') . ')')
            . ' AND '
            . (empty($search['zip']) ? '1=1' : 'UPPER(va.zip) ?LIKE? UPPER(' . $DB->Escape('%' . $search['zip'] . '%') . ')')
            . ' AND '
            . (empty($search['city']) ? '1=1' : 'UPPER(va.city) ?LIKE? UPPER(' . $DB->Escape('%' . $search['city'] . '%') . ')')
            . ')';
    }

    if ($search['count']) {
        return $DB->GetOne(
            'SELECT COUNT(DISTINCT t.id)
            FROM rttickets t
            ' . implode(' ', $join) . '
            LEFT JOIN (SELECT MAX(createtime) AS lastmodified, ticketid FROM rtmessages GROUP BY ticketid) m ON m.ticketid = t.id
            LEFT JOIN rtticketcategories tc ON t.id = tc.ticketid
            LEFT JOIN rtqueues ON (rtqueues.id = t.queueid)
            LEFT JOIN vusers ON (t.owner = vusers.id)
            LEFT JOIN vusers AS e ON (t.verifierid = vusers.id)
            LEFT JOIN customeraddressview c ON c.id = t.customerid
            LEFT JOIN vaddresses va ON va.id = t.address_id
            WHERE '
            . (!empty($where) ? '(' . implode($op, $where) . ')' : '1 = 1')
            . (!empty($where_AND) ? ' AND (' . implode(' AND ', $where_AND) . ')' : '')
        );
    }

    $result = $DB->GetAll('SELECT DISTINCT t.id, t.customerid, t.subject, t.state, t.owner AS ownerid, t.service, t.type,
		t.address_id, va.name AS vaname, va.city AS vacity, va.street, va.house, va.flat, c.address, c.city,
		vusers.name AS ownername, rtqueues.name as name, CASE WHEN t.customerid IS NULL THEN t.requestor ELSE '
        . $DB->Concat('UPPER(c.lastname)', "' '", 'c.name') . '
		END AS requestor, t.requestor AS req, t.createtime,
		(CASE WHEN m.lastmodified IS NULL THEN 0 ELSE m.lastmodified END) AS lastmodified, t.deleted, t.deltime,
		t.priority, t.verifierid, t.deadline,
        eventcountopened, eventcountclosed, 
		m3.messageid, COUNT(m2.id) AS delcount,
		ti.imagecount
		FROM rttickets t
		LEFT JOIN rtmessages m2 ON m2.ticketid = t.id AND m2.deleted = 1
		' . implode(' ', $join) . '
		LEFT JOIN (SELECT MAX(createtime) AS lastmodified, ticketid FROM rtmessages GROUP BY ticketid) m ON m.ticketid = t.id
		LEFT JOIN rtticketcategories tc ON t.id = tc.ticketid
		LEFT JOIN rtqueues ON (rtqueues.id = t.queueid)
		LEFT JOIN vusers ON (t.owner = vusers.id)
		LEFT JOIN vusers AS e ON (t.verifierid = vusers.id)
		LEFT JOIN customeraddressview c ON c.id = t.customerid
		LEFT JOIN vaddresses va ON va.id = t.address_id
        LEFT JOIN (
            SELECT ticketid, COUNT(*) AS imagecount
            FROM rtattachments a
            JOIN rtmessages ON rtmessages.id = a.messageid
            WHERE a.contenttype ?LIKE? ' . $DB->Escape('image/%') . '
            GROUP BY ticketid
        ) ti ON ti.ticketid = t.id
        LEFT JOIN (
            SELECT SUM(CASE WHEN closed = 0 THEN 1 ELSE 0 END) AS eventcountopened,
                SUM(CASE WHEN closed = 1 THEN 1 ELSE 0 END) AS eventcountclosed,
                ticketid FROM events
            WHERE ticketid IS NOT NULL
            GROUP BY ticketid
        ) ev ON ev.ticketid = t.id
        WHERE '
        . (!empty($where) ? '(' . implode($op, $where) . ')' : '1 = 1')
        . (!empty($where_AND) ? ' AND (' . implode(' AND ', $where_AND) . ')' : '')
        . ' GROUP BY t.id, t.customerid, t.subject, t.state, t.owner, t.service, t.type,
			t.address_id, va.name, va.city, va.street, va.house, va.flat, c.address, c.city,
			vusers.name, rtqueues.name,
			t.requestor, c.lastname, c.name, t.createtime, m.lastmodified, t.deleted, t.deltime, t.priority,
			t.verifierid, t.deadline, eventcountopened, eventcountclosed, m3.messageid, ti.imagecount '
        . ($sqlord !='' ? $sqlord . ' ' . $direction : '')
        . (isset($search['limit']) ? ' LIMIT ' . $search['limit'] : '')
        . (isset($search['offset']) ? ' OFFSET ' . $search['offset'] : ''));

    if ($result) {
        $customerAccess = [];
        foreach ($result as &$ticket) {
            if (!empty($ticket['customerid'])) {
                if (!isset($customerAccess[$ticket['customerid']])) {
                    $customerAccess[$ticket['customerid']] = $LMS->checkUserCustomerPermission($ticket['customerid']);
                }
                if (!$customerAccess[$ticket['customerid']]) {
                    $ticket['customerid'] = null;
                    $ticket['address'] = '';
                    $ticket['city'] = '';
                }
            }
            if (!isset($ticket['custid']) || !$ticket['custid']) {
                if (!empty($ticket['req'])) {
                    [$ticket['requestor'], $ticket['requestor_mail']] = sscanf($ticket['req'], "%[^<]<%[^>]");
                }
            } else {
                [$ticket['requestor_mail']] = sscanf($ticket['req'], "<%[^>]");
            }

            if (!empty($ticket['deadline'])) {
                $ticket['deadline_diff'] = $ticket['deadline']-time();
                $days = floor(($ticket['deadline_diff']/86400));
                $hours = round(($ticket['deadline_diff']-($days*86400))/3600);
                $ticket['deadline_days'] = abs($days);
                $ticket['deadline_hours'] = abs($hours);
            }
        }
        unset($ticket);
    }

    $result['order'] = $order;
    $result['direction'] = $direction;

    return $result;
}

$categories = $LMS->GetUserCategories(Auth::GetCurrentUser());

$layout['pagetitle'] = trans('Ticket Search');

if (isset($_POST['search'])) {
    $search = $_POST['search'];
} elseif (isset($_GET['page']) || isset($_GET['o']) || isset($_GET['quicksearch'])) {
    $SESSION->restore('rtsearch', $search);
}

if (isset($_GET['id'])) {
    $search['custid'] = $_GET['id'];
    $search['queue'] = null;
}

if (isset($_GET['state'])) {
    $search = array(
        'state' => $_GET['state'],
        'subject' => '',
        'body' => array(
            'message' => '',
            'regexp' => false,
        ),
        'custid' => '0',
        'address' => '',
        'zip' => '',
        'city' => '',
        'name' => '',
        'email' => '',
        'owner' => '0',
        'queue' => null,
        'uptime' => '',
        'catids' => null
    );
}

if (!isset($_GET['o'])) {
    $SESSION->restore('rto', $o);
} else {
    $o = $_GET['o'];
}

$SESSION->save('rto', $o);

if ($SESSION->is_set('rtp') && !isset($_GET['page']) && !isset($search)) {
    $SESSION->restore('rtp', $_GET['page']);
}

if (isset($search) || isset($_GET['s'])) {
    if (!empty($search['queue'])) {
        if (is_array($search['queue'])) {
            foreach ($search['queue'] as $queue) {
                if (!$LMS->GetUserRightsRT(Auth::GetCurrentUser(), $queue)) {
                    $error['queue'] = trans('You have no privileges to review this queue!');
                }
            }
        }
    }

    if (!isset($search['categories'])) {
        $search['catids'] = null;
    } else {
        $search['catids'] = $search['categories'];
    }

    if (!$error) {
        $search['count'] = true;
        $search['total'] = intval(RTSearch($search, $o));

        $search['page'] = intval((! isset($_GET['page']) ? 1 : $_GET['page']));
        $search['limit'] = intval(ConfigHelper::getConfig(
            'rt.ticketlist_pagelimit',
            ConfigHelper::getConfig('phpui.ticketlist_pagelimit', $search['total'])
        ));
        $search['offset'] = ($search['page'] - 1) * $search['limit'];

        $search['count'] = false;
        $queue = RTSearch($search, $o);

        $pagination = LMSPaginationFactory::getPagination(
            $search['page'],
            $search['total'],
            $search['limit'],
            ConfigHelper::checkConfig('phpui.short_pagescroller')
        );

        $search['order'] = $queue['order'];
        $search['direction'] = $queue['direction'];
        $search['queue'] = $search['queue'] ?? 0;

        unset($queue['order']);
        unset($queue['direction']);

        $SESSION->save('rtp', $page ?? 0);
        $SESSION->save('rtsearch', $search);

        $SMARTY->assign('pagination', $pagination);
        $SMARTY->assign('queue', $queue);
        $SMARTY->assign('filter', $search);
        $SMARTY->display('rt/rtsearchresults.html');
        $SESSION->close();
        die;
    }
} else {
    if (!empty($categories)) {
        foreach ($categories as $category) {
            $category['checked'] = true;
            $ncategories[] = $category;
        }
    }
    $categories = $ncategories ?? [];
}

function netnode_changed($netnodeid, $netdevid)
{
    global $LMS, $SMARTY;

    $JSResponse = new xajaxResponse();

    $search = array();
    if (!empty($netnodeid)) {
        $search['netnode'] = $netnodeid;
    }
    $netdevlist = $LMS->GetNetDevList('name', $search);
    unset($netdevlist['total'], $netdevlist['order'], $netdevlist['direction']);

    $SMARTY->assign('netdevlist', $netdevlist);
    $SMARTY->assign('ticket', array('netdevid' => $netdevid));
    $SMARTY->assign('form', 'search');
    $content = $SMARTY->fetch('rt' . DIRECTORY_SEPARATOR . 'rtnetdevs.html');
    $JSResponse->assign('rtnetdevs', 'innerHTML', $content);

    return $JSResponse;
}

$LMS->InitXajax();
$LMS->RegisterXajaxFunction('netnode_changed');
$SMARTY->assign('xajax', $LMS->RunXajax());

$SESSION->add_history_entry();

$netnodelist = $LMS->GetNetNodeList();
unset($netnodelist['total'], $netnodelist['order'], $netnodelist['direction']);

$netdevlist = $LMS->GetNetDevList();
unset($netdevlist['total'], $netdevlist['order'], $netdevlist['direction']);

$SMARTY->assign('queuelist', $LMS->GetQueueList(array('stats' => false)));
$SMARTY->assign('categories', $categories);
$SMARTY->assign('netnodelist', $netnodelist);
$SMARTY->assign('netdevlist', $netdevlist);
$SMARTY->assign('userlist', $LMS->GetUserNames());
$SMARTY->assign('customerlist', $LMS->GetAllCustomerNames());
$SMARTY->assign('search', $search ?? null);
$SMARTY->assign('error', $error);
$SMARTY->display('rt/rtsearch.html');
