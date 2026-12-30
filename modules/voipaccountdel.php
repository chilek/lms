<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$voipaccountid = intval($_GET['id']);
$voipaccountlogin = $LMS->GetVoipAccountLogin($voipaccountid);

if (!$LMS->VoipAccountExists($voipaccountid)) {
    $layout['pagetitle'] = trans('Delete VoIP Account $a', $voipaccountlogin);
    $body = '<p>' . trans('Incorrect ID number') . '</p>';
    $body .= '<a href="?' . $SESSION->get_history_entry() . '">' . trans('Back') . '</a></p>';
    $SMARTY->assign('body', $body);
    $SMARTY->display('dialog.html');
} else {
    $owner = $LMS->GetVoipAccountOwner($voipaccountid);
    $LMS->DeleteVoipAccount($voipaccountid);
    $SESSION->redirect_to_history_entry('m=customerinfo&id=' . $owner);
}
