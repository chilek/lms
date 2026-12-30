<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function getUsersForGroup($groupid)
{
    global $LMS;
    $DB = LMSDB::getInstance();

    $JSResponse = new xajaxResponse();

    if (empty($groupid)) {
        $users = null;
    } elseif (intval($groupid) == -1) {
        $users = array(Auth::GetCurrentUser());
    } else {
        $users = $LMS->UsergroupGetActiveUserid($groupid);
    }

    $JSResponse->call('update_user_selection', $users);

    return $JSResponse;
}

$LMS->RegisterXajaxFunction(array('getUsersForGroup'));
