<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2024 LMS Developers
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

$layout['pagetitle'] = trans('VoIP Accounts List');

$SESSION->add_history_entry();

if (!isset($_GET['o'])) {
    $SESSION->restore('nlo', $o);
} else {
    $o = $_GET['o'];
}
$SESSION->save('nlo', $o);

$search = array(
    'serviceproviderid' => null,
);
if (isset($_POST['search'])) {
    $search = $_POST['search'];
} else {
    $SESSION->restore('valsearch', $search);
}
$SESSION->save('valsearch', $search);

$voipaccountlist = $LMS->GetVoipAccountList($o, $search, null);
$listdata['total'] = $voipaccountlist['total'];
$listdata['order'] = $voipaccountlist['order'];
$listdata['direction'] = $voipaccountlist['direction'];
$listdata['search'] = $search;

unset($voipaccountlist['total']);
unset($voipaccountlist['order']);
unset($voipaccountlist['direction']);

$hook_data = $plugin_manager->executeHook(
    'voipaccountlist_init',
    array(
        'voipaccountlist' => $voipaccountlist,
        'listdata' => $listdata,
    )
);

$voipaccountlist = $hook_data['voipaccountlist'];
$listdata = $hook_data['listdata'];

if ($SESSION->is_set('valp') && !isset($_GET['page'])) {
    $SESSION->restore('valp', $_GET['page']);
}

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$pagelimit = ConfigHelper::getConfig('phpui.voipaccountlist_pagelimit', $listdata['total']);
$start = ($page - 1) * $pagelimit;
if ($start > count($voipaccountlist)) {
    $start = floor(count($voipaccountlist) / $pagelimit);
}
$SESSION->save('valp', $page);

$hook_data = $plugin_manager->executeHook(
    'voipaccountlist_before_display',
    array(
        'voipaccountlist' => $voipaccountlist,
        'listdata' => $listdata,
        'smarty' => $SMARTY,
    )
);

$voipaccountlist = $hook_data['voipaccountlist'];
$listdata = $hook_data['listdata'];

$LMS->InitXajax();
$SMARTY->assign('xajax', $LMS->RunXajax());

$SMARTY->assign('page', $page);
$SMARTY->assign('pagelimit', $pagelimit);
$SMARTY->assign('start', $start);
$SMARTY->assign('voipaccountlist', $voipaccountlist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('voipaccount/voipaccountlist.html');
