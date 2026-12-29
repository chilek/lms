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

include(LIB_DIR . DIRECTORY_SEPARATOR . 'dns.php');

$d = intval($_GET['d']);

$record = $DB->GetRow('SELECT name AS domainname, id AS domain_id FROM domains WHERE id = ?', array($d));
if (!$record) {
    $SESSION->redirect('?m=domainlist');
}

$ownerId = $DB->GetOne('SELECT ownerid FROM domains WHERE id = ?', [intval($record['domain_id'])]);
if ($ownerId && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

if (isset($_POST['record'])) {
    $rec = $_POST['record'];

    foreach ($rec as $idx => $val) {
                $rec[$idx] = trim(strip_tags($val));
    }

    $record = array_merge($rec, $record);

    if ($record['type'] == 'SOA') {
        if ($DB->GetOne('SELECT 1 FROM records WHERE type=\'SOA\' AND domain_id=?', array($record['domain_id']))) {
            $error['type'] = trans('SOA record already exists');
        }
    }

    if (!ctype_digit($record['ttl']) || (int) $record['ttl'] <= 0) {
        $error['ttl'] = trans('Wrong TTL');
    }

    // call validate... after all checks
    if (!$error) {
            validate_dns_record($record, $error);
    }

    if (!$error) {
        if (strlen($record['name'])) {
            $record['name'] = trim($record['name'], '.') . '.';
        }
        $record['name'] .= $record['domainname'];

        $DB->Execute(
            'INSERT INTO records (name, type, content, ttl, prio, domain_id)
			VALUES (?, ?, ?, ?, ?, ?)',
            array(
                $record['name'],
                $record['type'],
                $record['content'],
                $record['ttl'],
                $record['prio'],
                $record['domain_id']
            )
        );

        update_soa_serial($record['domain_id']);

        $SESSION->redirect('?m=recordlist&d=' . $record['domain_id']);
    }
} else {
    $record['prio'] = 0;
}

$layout['pagetitle'] = trans('New DNS Record');

if (empty($record['ttl'])) {
    $record['ttl'] = ConfigHelper::getConfig('zones.default_ttl');
    $error['ttl'] = '';
}

$SESSION->add_history_entry();

$SMARTY->assign('record', $record);
$SMARTY->assign('error', $error);
$SMARTY->display('record/recordedit.html');
