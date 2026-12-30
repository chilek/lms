<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Notices'), // Display name
    'notices',      // Module name - must be the same as directory name
    trans('Shows notices'), // Tip
    40,         // Priority
    trans('This module is for showing notices for your customer'),   // Description
    null,
    'lms-ui-icon-message fa-fw'
);

require_once('UserpanelNoticeHandler.php');
$notice_handler = new UserpanelNoticeHandler($DB, $SMARTY, $SESSION->id ?? null);

$USERPANEL->registerCallback('notices', function ($db, $smarty, $mod_dir) use ($notice_handler) {
    $urgent_notice = $notice_handler->getUrgentNotice();
    $smarty->assign('urgent_notice', $urgent_notice);

    $unread_notices = $notice_handler->getUnreadNotices();
    $smarty->assign('unread_notices', $unread_notices);

    if (!empty($urgent_notice)) {
        $notice_handler->markNoticeAsRead($urgent_notice['id']);
    }

    global $module_dir;
    $old_module_dir = $module_dir;
    $module_dir = $mod_dir;

    $html = $smarty->fetch('module:notices-callback-handler.html');

    $module_dir = $old_module_dir;

    return $html;
});
