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

$id = intval($_GET['id'] ?? 0);

$record = $DB->GetRow('SELECT d.name AS domainname, r.*
	FROM domains d, records r
	WHERE r.domain_id = d.id AND r.id = ?', array($id));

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

    unset($rec['id'], $rec['domain_id'], $rec['domainname']);
    $record = array_merge($record, $rec);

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
            'UPDATE records SET name = ?, type = ?, content = ?, ttl = ?, prio = ?
			WHERE id = ?',
            array($record['name'],
                $record['type'],
                $record['content'],
                $record['ttl'],
                $record['prio'],
                $record['id']
            )
        );

        update_soa_serial($record['domain_id']);

        $SESSION->redirect('?m=recordlist&d=' . $record['domain_id']);
    }

    $SMARTY->assign('error', $error);
} else {
    parse_dns_record($record);
}

$layout['pagetitle'] = trans('DNS Record Edit');

$SESSION->add_history_entry();

$SMARTY->assign('record', $record);
$SMARTY->display('record/recordedit.html');
