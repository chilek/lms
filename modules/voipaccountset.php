<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$ownerid = $_GET['ownerid'] ?? 0;
$access  = isset($_GET['access']) ? 1 : 0;
$id      = $_GET['id'] ?? 0;

// All customer's voipaccounts
if ($ownerid && is_scalar($ownerid) && $LMS->checkUserCustomerPermission($ownerid)) {
    $res = $LMS->VoipAccountSetU($ownerid, $access);

    if ($res) {
        $data = array('ownerid' => $ownerid, 'access' => $access);
        $LMS->ExecHook('voip_account_set_after', $data);
    }

    $backid = $ownerid;
    $redir = $SESSION->remove_history_entry();
    if ($SESSION->get('lastmodule') == 'customersearch') {
        $redir .= '&search=1';
    }

    $SESSION->redirect('?' . $redir . '#' . $backid);
}

// One voip account
if ($id && $LMS->VoipAccountExists($id)) {
    $res = $LMS->VoipAccountSet($id);
    $backid = $id;

    if ($res) {
        $data = array('voipaccountid' => $id);
        $LMS->ExecHook('voip_account_set_after', $data);
    }
} else if (!empty($_POST['marks'])) {
    // Selected voipaccounts
    $voipaccounts = array();
    foreach ($_POST['marks'] as $id) {
        if ($LMS->VoipAccountExists($id) && $LMS->VoipAccountSet($id, $access)) {
            $voipaccounts[] = $id;
        }
    }
    if (!empty($voipaccounts)) {
        $data = array('voipaccounts' => $voipaccounts);
        $LMS->ExecHook('voip_account_set_after', $data);
    }
}

$SESSION->redirect('?' . $SESSION->remove_history_entry() . (isset($backid) ? '#' . $backid : ''));
