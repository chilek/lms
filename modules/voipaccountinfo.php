<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!preg_match('/^[0-9]+$/', $_GET['id'])) {
    $SESSION->redirect('?m=voipaccountlist');
}

if (!$LMS->VoipAccountExists($_GET['id'])) {
    if (isset($_GET['ownerid'])) {
        $SESSION->redirect('?m=customerinfo&id=' . $_GET['ownerid']);
    } else {
        $SESSION->redirect('?m=voipaccountlist');
    }
}

$voipaccountid = $_GET['id'];
$voipaccountinfo = $LMS->GetVoipAccount($voipaccountid);
$customerid = $voipaccountinfo['ownerid'];

include(MODULES_DIR . '/customer.inc.php');

$SESSION->add_history_entry();

if (!isset($_GET['ownerid'])) {
    $SESSION->add_history_entry($SESSION->remove_history_entry() . '&ownerid=' . $customerid);
}

$layout['pagetitle'] = trans('VoIP Account Info: $a', $voipaccountinfo['login']);

$hook_data = $plugin_manager->executeHook(
    'voipaccountinfo_before_display',
    array(
        'voipaccountinfo' => $voipaccountinfo,
        'smarty' => $SMARTY,
    )
);

$voipaccountinfo = $hook_data['voipaccountinfo'];

$LMS->InitXajax();
$SMARTY->assign('xajax', $LMS->RunXajax());

$SMARTY->assign('voipaccountinfo', $voipaccountinfo);
$SMARTY->display('voipaccount/voipaccountinfo.html');
