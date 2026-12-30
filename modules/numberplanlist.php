<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if ($SESSION->is_set('nplp') && !isset($_GET['page'])) {
    $SESSION->restore('nplp', $_GET['page']);
}

if (!isset($_POST['divisionid'])) {
    $SESSION->restore('npldivisionid', $divisionid);
} else {
    $divisionid = $_POST['divisionid'];
}
$SESSION->save('npldivisionid', $divisionid);

if (!isset($_POST['userid'])) {
    $SESSION->restore('npluserid', $userid);
} else {
    $userid = $_POST['userid'];
}
$SESSION->save('npluserid', $userid);

if (!isset($_POST['type'])) {
    $SESSION->restore('npltype', $type);
} else {
    $type = $_POST['type'];
}
$SESSION->save('npltype', $type);

$layout['pagetitle'] = trans('Numbering Plans List');

$params = array(
    'count' => true,
    'divisionid' => $divisionid,
    'userid' => $userid,
    'type' => $type,
);

$count = $LMS->getNumberPlanList($params);

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = intval(ConfigHelper::getConfig('phpui.numberplanlist_pagelimit', $count));
$offset = ($page - 1) * $limit;
if ($offset > $count) {
    $offset = 0;
    $page = 1;
}

$SESSION->save('nplp', $page);

$pagination = LMSPaginationFactory::getPagination($page, $count, $limit, ConfigHelper::checkConfig('phpui.short_pagescroller'));

$params['count'] = false;
$params['offset'] = $offset;
$params['limit'] = $limit;

$numberplanlist = $LMS->getNumberPlanList($params);

$SESSION->add_history_entry();

$divisions = $LMS->GetDivisions();
$users = $LMS->GetUsers(array(
    'divisions' => implode(',', array_keys($divisions)),
    'order' => 'rname,asc',
));

$SMARTY->assign('pagination', $pagination);
$SMARTY->assign('divisions', $divisions);
$SMARTY->assign('divisionid', $divisionid);
$SMARTY->assign('userid', $userid);
$SMARTY->assign('users', $users);
$SMARTY->assign('type', $type);

$SMARTY->assign('numberplanlist', $numberplanlist);

$SMARTY->display('numberplan/numberplanlist.html');
