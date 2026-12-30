<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if (!$id || !$LMS->NetworkExists($id)) {
    $SESSION->redirect_to_history_entry();
}

$network = $LMS->GetNetworkRecord($id);

if ($network['assigned']) {
    $error['delete'] = true;
}

if (!$error) {
    $LMS->NetworkDelete($network['id']);
    $SESSION->redirect('?m=' . $SESSION->get('lastmodule') . '&id=' . $_GET['id']);
} else {
    $layout['pagetitle'] = trans('Info Network: $a', $network['name']);
    $SMARTY->assign('network', $network);
    $SMARTY->assign('networks', $LMS->GetNetworks());
    $SMARTY->assign('error', $error);
    $SMARTY->display('net/netinfo.html');
}
