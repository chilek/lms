<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_GET['id'])) {
    $ids = array(intval($_GET['id']));
} elseif (isset($_POST['customerassignments']) && is_array($_POST['customerassignments'])) {
    $ids = Utils::filterIntegers($_POST['customerassignments']);
}

if (isset($_GET['cid'])) {
    $cid = intval($_GET['cid']);
}

if (isset($ids) || isset($cid)) {
    if (isset($ids)) {
        if (!empty($ids)) {
            $customer = $DB->GetOne('SELECT a.customerid
				FROM assignments a
				JOIN customerview c ON (c.id = a.customerid)
				WHERE a.id = ?', array(reset($ids)));
        }
    } else {
        $customer = $DB->GetOne('SELECT id FROM customerview
			WHERE id = ?', array($cid));
        $ids = $DB->GetCol('SELECT id FROM assignments
			WHERE customerid = ?', array($cid));
    }

    if (empty($customer)) {
        $SESSION->redirect_to_history_entry();
    }

    if (!empty($ids)) {
        $ids = $DB->GetCol('SELECT id FROM assignments WHERE id IN ? AND customerid = ?', array($ids, $customer));
    }

    if (!empty($ids)) {
        $DB->BeginTrans();
        foreach ($ids as $id) {
            $LMS->DeleteAssignment($id);
        }
        $DB->CommitTrans();
    }

    $backto = $SESSION->get_history_entry();
    // infinite loop prevention
    if (preg_match('/customerassignmentedit/', $backto)) {
        $backto = 'm=customerinfo&id=' . $customer;
    }
    $SESSION->redirect('?' . $backto);
}
