<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$page = max(0, intval($_GET['page'] ?? 0));

if (!$LMS->NetworkExists($id)) {
    $SESSION->redirect('?m=netlist');
}

if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'divide' && ConfigHelper::checkPrivilege('network_management')) {
    try {
        $LMS->SplitNetworkInHalf(intval($_GET['id']));
        $SESSION->redirect('?m=netinfo&id=' . intval($_GET['id']));
    } catch (Throwable $e) {
        $error['divide'] = trans($e->getMessage());
    }
}

if ($SESSION->is_set('ntlp.' . $id) && !isset($_GET['page'])) {
    $SESSION->restore('ntlp.' . $id, $page);
}

$SESSION->save('ntlp.' . $id, $page);

$network = $LMS->GetNetworkRecord($id, $page, ConfigHelper::getConfig('phpui.networkhosts_pagelimit'));

$layout['pagetitle'] = trans('Info Network: $a', $network['name']);

$SESSION->add_history_entry();

$SMARTY->assign('network', $network);
$SMARTY->display('net/netinfo.html');
