<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->checkUserEventPermission(intval($_GET['id']))) {
    access_denied();
}

$aet = ConfigHelper::getConfig('rt.allow_modify_resolved_tickets_newer_than', 86400);

$event = $LMS->GetEvent(intval($_GET['id']));

$SMARTY->assign('aet', $aet);
$SMARTY->assign('event', $event);

$SMARTY->display('event/eventinfoshort.html');
