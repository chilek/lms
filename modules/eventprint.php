<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$date = $_GET['day'] ?? 0;

if (empty($date)) {
    $date = strtotime('today');
}

[$year, $month, $day] = explode('/', date('Y/m/d', $date));

$eventlist = $LMS->GetEventList(
    array(
        'year' => $year,
        'month' => $month,
        'day' => $day,
        'forward' => 1,
        'userid' => $_GET['a'] ?? 0,
        'type' => $_GET['t'] ?? 0,
        'customerid' => $_GET['u'],
        'privacy' => $_GET['privacy'],
        'closed' => $_GET['closed'],
        'singleday' => true,
        'count' => false,
    )
);

//$eventlist = GetEvents($date, $_GET['a'], $_GET['t'], $_GET['u'], intval($_GET['privacy']), $_GET['closed']);

$layout['pagetitle'] = trans('Timetable');

$SESSION->add_history_entry();

$SMARTY->assign('eventlist', $eventlist);
$SMARTY->assign('date', $date);
$SMARTY->display('event/eventprint.html');
