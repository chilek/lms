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

$layout['pagetitle'] = trans('Cash Operations Import');

if (isset($_GET['action']) && $_GET['action'] == 'csv') {
    $search = array('"', "\n");
    $replace = array('""', ' ');

    if (isset($_GET['division']) && $_GET['division'] != '') {
        if (intval($_GET['division'])) {
            $div = ' AND c.divisionid = ' . intval($_GET['division']);
        } else {
            $div = ' AND c.divisionid IS NULL';
        }
    } else {
        $div = '';
    }

    $filename = 'import-' . date('Y-m-d') . ($div ? '-' . intval($_GET['division']) : '') . '.csv';

    header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: public');

    if ($importlist = $DB->GetAll('SELECT i.date, i.value, i.customer, i.description,
		i.customerid, c.divisionid, ' . $DB->Concat('UPPER(lastname)', "' '", 'name') . ' AS customername
		FROM cashimport i
		LEFT JOIN customerview c ON (i.customerid = c.id)
		WHERE i.closed = 0 AND i.value > 0'
        . $div
        . ' ORDER BY i.date')) {
        foreach ($importlist as $idx => $row) {
            printf(
                "%s,%s,\"%s\",\"%s\"\r\n",
                date('Y-m-d', $row['date']),
                str_replace(',', '.', $row['value']),
                str_replace($search, $replace, $row['customername'] ?: $row['customer']),
                str_replace($search, $replace, $row['description'])
            );
        }
    }
    die;
} elseif (isset($_GET['action']) && $_GET['action'] == 'txt') {
    $filename = 'import-' . date('Y-m-d') . '.txt';

    header('Content-Type: text/plain');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: public');

    if ($importlist = $DB->GetAll('SELECT i.date, i.value, i.customer, i.description,
		i.customerid, ' . $DB->Concat('UPPER(lastname)', "' '", 'name') . ' AS customername
		FROM cashimport i
		LEFT JOIN customerview c ON (i.customerid = c.id)
		WHERE i.closed = 0 AND i.value > 0'
        . ' ORDER BY i.date')) {
        foreach ($importlist as $idx => $row) {
            printf(
                "%s\t%s\t%s\t%s\r\n",
                date('Y-m-d', $row['date']),
                str_replace(',', '.', $row['value']),
                $row['customername'] ?: $row['customer'],
                str_replace("\n", ' ', $row['description'])
            );
        }
    }
    die;
} elseif (isset($_GET['action'], $_POST['marks']) && $_GET['action'] == 'delete') {
    if ($marks = $_POST['marks']) {
        foreach ($marks as $id) {
            $customerid = $DB->GetOne('SELECT customerid FROM cashimport WHERE id = ?', array(intval($id)));
            if (!empty($customerid) && !$LMS->checkUserCustomerPermission($customerid)) {
                continue;
            }
            $DB->Execute(
                'UPDATE cashimport SET closed = 1 WHERE id = ?',
                array($id)
            );
            if ($SYSLOG) {
                [$customerid, $sourceid, $sourcefileid] = array_values(
                    $DB->GetRow('SELECT customerid, sourceid, sourcefileid
						FROM cashimport WHERE id = ?', array($id))
                );
                $args = array(
                    SYSLOG::RES_CASHIMPORT => $id,
                    SYSLOG::RES_CUST => $customerid,
                    SYSLOG::RES_CASHSOURCE => $sourceid,
                    SYSLOG::RES_SOURCEFILE => $sourcefileid,
                    'closed' => 1,
                );
                $SYSLOG->AddMessage(SYSLOG::RES_CASHIMPORT, SYSLOG::OPER_UPDATE, $args);
            }
        }
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'save') {
    if (!empty($_POST['customer'])) {
        foreach ($_POST['customer'] as $idx => $id) {
            $customerid = $DB->GetOne('SELECT customerid FROM cashimport WHERE id = ?', array(intval($idx)));
            if ((!empty($customerid) && !$LMS->checkUserCustomerPermission($customerid))
                || (!empty($id) && !$LMS->checkUserCustomerPermission(intval($id)))) {
                continue;
            }
            $DB->Execute(
                'UPDATE cashimport SET customerid = ? WHERE id = ?',
                array(empty($id) ? null : $id, $idx)
            );
            if ($SYSLOG) {
                [$sourceid, $sourcefileid] = array_values(
                    $DB->GetRow('SELECT sourceid, sourcefileid
                    FROM cashimport WHERE id = ?', array($idx))
                );

                if (!empty($id)) {
                    $args[SYSLOG::RES_CUST] = $id;
                }

                $args = array(
                    SYSLOG::RES_CASHIMPORT => $idx,
                    SYSLOG::RES_CASHSOURCE => $sourceid,
                    SYSLOG::RES_SOURCEFILE => $sourcefileid,
                );
                $SYSLOG->AddMessage(SYSLOG::RES_CASHIMPORT, SYSLOG::OPER_UPDATE, $args);
            }
        }
    }
} elseif (isset($_POST['marks'])) {
    $marks = (array) $_POST['marks'];
    $customers = $_POST['customer'];

    foreach ($marks as $idx => $id) {
        if (empty($customers[$id])) {
            $error[$id] = trans('Customer not selected!');
            unset($marks[$idx]);
        } else {
            $marks[$idx] = $customers[$id];
        }
    }

    $marks = Utils::filterIntegers($marks);

    if (!empty($marks)) {
        $allowedMarks = $DB->GetCol(
            'SELECT id FROM cashimport
            WHERE id IN ?
                AND (customerid IS NULL OR customerid IN (SELECT id FROM customerview))',
            [
                array_keys($marks),
            ]
        );
        if (empty($allowedMarks)) {
            $allowedMarks = [];
        }
        $allowedMarks = array_flip($allowedMarks);
        $marks = array_filter(
            $marks,
            function ($customerId, $markIdx) use ($allowedMarks) {
                return isset($allowedMarks[$markIdx]);
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    if (!empty($marks)) {
        $LMS->CashImportCommit($marks);
    }
}

$divisions = $LMS->GetDivisions(array('order' => 'name'));

$divisions[0] = array('id' => 0, 'name' => '');

$division_names = array();

if ($importlist = $DB->GetAll(
    'SELECT
        i.*,
        c.divisionid,
        cs.name AS sourcename
    FROM cashimport i
    LEFT JOIN customerview c ON i.customerid = c.id
    LEFT JOIN cashsources cs ON cs.id = i.sourceid
    WHERE i.closed = 0
        AND i.value > 0
    ORDER BY i.id'
)) {
    $listdata['total'] = count($importlist);

    foreach ($importlist as $idx => $row) {
        $divisionid = $row['divisionid'];
        if (!empty($row['divisionid']) && isset($divisions[$divisionid])) {
            $division = $divisions[$divisionid];
            if (!isset($division_names[$division['name']][$divisionid])) {
                $division_names[$division['name']][$divisionid] = $divisionid;
            }
        } else {
            $division = null;
        }

        if ($row['divisionid'] && isset($division)) {
            $divisions[$row['divisionid']]['list'][] = $row;
        } else {
            $divisions[0]['list'][] = $row;
        }

        unset($importlist[$idx]);
    }
}

$SESSION->add_history_entry();

$sourcefiles = $DB->GetAll('SELECT s.*, u.name AS username,
    (SELECT COUNT(*) FROM cashimport WHERE sourcefileid = s.id) AS count
    FROM sourcefiles s
    LEFT JOIN vusers u ON (u.id = s.userid)
    ORDER BY s.idate DESC');

$SMARTY->assign('divisions', $divisions);
$SMARTY->assign('division_names', $division_names);
$SMARTY->assign('listdata', $listdata ?? null);
$SMARTY->assign('error', $error);
$SMARTY->assign('sourcefiles', $sourcefiles);
if (!ConfigHelper::checkConfig('phpui.big_networks')) {
    $SMARTY->assign('customerlist', $LMS->GetCustomerNames());
}
$SMARTY->assign('sourcelist', $LMS->getCashSources());
$SMARTY->display('cash/cashimport.html');
