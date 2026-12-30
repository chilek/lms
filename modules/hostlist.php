<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function GetHostList()
{
    global $DB;
    $list = $DB->GetAll("SELECT id, name, description, lastreload FROM hosts ORDER BY name");
    return $list;
}

$layout['pagetitle'] = trans('Hosts List');

$hostlist = GetHostList();

$SESSION->add_history_entry();

$SMARTY->assign('hostlist', $hostlist);
$SMARTY->display('host/hostlist.html');
