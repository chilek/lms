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

function getMessageTemplate($tmplid)
{
    global $DB;

    $result = new xajaxResponse();
    $message = $DB->GetOne('SELECT message FROM templates WHERE id = ?', array($tmplid));
    $result->call('messageTemplateReceived', $message);

    return $result;
}

$LMS->InitXajax();
$LMS->RegisterXajaxFunction(array('getMessageTemplate'));
$SMARTY->assign('xajax', $LMS->RunXajax());

$setwarnings = $_POST['setwarnings'] ?? array();

if (isset($setwarnings['mcustomerid']) && is_array($setwarnings['mcustomerid'])) {
    $warnon = $setwarnings['warnon'] ?? false;
    $warnoff = $setwarnings['warnoff'] ?? false;
    $message = $setwarnings['message'] ?? null;

    $msgtmplid = intval($setwarnings['tmplid']);
    $msgtmploper = intval($setwarnings['tmploper']);
    $msgtmplname = $setwarnings['tmplname'];
    if ($msgtmploper > 1) {
        switch ($msgtmploper) {
            case 2:
                if (empty($msgtmplid)) {
                    break;
                }
                $LMS->UpdateMessageTemplate($msgtmplid, TMPL_WARNING, null, '', null, null, $setwarnings['message']);
                break;
            case 3:
                if (!strlen($msgtmplname)) {
                    break;
                }
                $LMS->AddMessageTemplate(TMPL_WARNING, $msgtmplname, '', null, null, $setwarnings['message']);
                break;
        }
    }

    $cids = array_filter($setwarnings['mcustomerid'], static function ($id) {
        return (is_int($id) || is_string($id))
            && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) !== false;
    });
    if (!empty($cids)) {
        $cids = $DB->GetCol('SELECT id FROM customerview WHERE id IN ?', [$cids]) ?: [];
    }
    if (!empty($cids)) {
        $LMS->NodeSetWarnU($cids, $warnon ? 1 : 0);
        if (isset($message)) {
            $DB->Execute(
                'UPDATE customers SET message = ? WHERE id IN ?',
                [$message, $cids]
            );
            if ($SYSLOG) {
                foreach ($cids as $cid) {
                    $args = array(
                    SYSLOG::RES_CUST => $cid,
                    'message' => $message
                    );
                    $SYSLOG->AddMessage(SYSLOG::RES_CUST, SYSLOG::OPER_UPDATE, $args);
                }
            }
        }
    }

    $SESSION->save('warnmessage', $message);
    $SESSION->save('warnon', $warnon);
    $SESSION->save('warnoff', $warnoff);

    $SESSION->redirect_to_history_entry();
}

if (isset($_GET['search'])) {
    $search = $SESSION->get('customersearch', true) ?? $SESSION->get('customersearch');
    $SESSION->restore('cslo', $order);
    $SESSION->restore('csls', $state);
    $SESSION->restore('cslsk', $statesqlkey);
    $SESSION->restore('csln', $network);
    $SESSION->restore('cslng', $nodegroup);
    $SESSION->restore('cslg', $customergroup);
    $sqlskey = $SESSION->get('cslk', true) ?? $SESSION->get('cslk');
    $SESSION->restore('csld', $division);

    $customerlist = $LMS->GetCustomerList(compact(
        'order',
        'state',
        'statesqlkey',
        'network',
        'customergroup',
        'search',
        'time',
        'sqlskey',
        'nodegroup',
        'division'
    ));

    unset($customerlist['total']);
    unset($customerlist['state']);
    unset($customerlist['network']);
    unset($customerlist['customergroup']);
    unset($customerlist['direction']);
    unset($customerlist['order']);
    unset($customerlist['below']);
    unset($customerlist['over']);

    $selected = array();
    if ($customerlist) {
        foreach ($customerlist as $row) {
            $selected[$row['id']] = $row['id'];
        }
    }

    $SMARTY->assign('selected', $selected);
}

$layout['pagetitle'] = trans('Notices');

$customerlist = $DB->GetAllByKey('SELECT c.id AS id, MAX(warning) AS warning, '.
            $DB->Concat('UPPER(lastname)', "' '", 'c.name').' AS customername 
		    FROM customerview c 
		    LEFT JOIN nodes ON c.id = ownerid 
		    WHERE deleted = 0 
		    GROUP BY c.id, lastname, c.name 
		    ORDER BY customername ASC', 'id');

$SMARTY->assign('messagetemplates', $LMS->GetMessageTemplates(TMPL_WARNING));
$SMARTY->assign('warnmessage', $SESSION->get('warnmessage'));
$SMARTY->assign('warnon', $SESSION->get('warnon'));
$SMARTY->assign('warnoff', $SESSION->get('warnoff'));
$SMARTY->assign('customerlist', $customerlist);
$SMARTY->display('customer/customerwarnings.html');
