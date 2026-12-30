<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function module_main()
{
    global $SESSION, $LMS, $DB;

    $divisionUrl = $DB->GetOne(
        'SELECT userpanel_url FROM divisions WHERE id = ?',
        [$LMS->GetCustomerDivision($SESSION->id)]
    );
    $SESSION->LogOut();

    $logoutUrl = (string) ConfigHelper::getConfig('userpanel.logout_url');
    $logoutPattern = '#\A(https?://[A-Za-z0-9.-]+(?::[0-9]+)?(?:/[A-Za-z0-9._~:/?&=%+\-]*)?|/(?!/)[A-Za-z0-9._~:/?&=%+\-]*|\?[A-Za-z0-9._~:/?&=%+\-]*)\z#';
    if (preg_match($logoutPattern, $logoutUrl, $logoutMatch)) {
        header('Location: ' . $logoutMatch[1]);
        die;
    }

    header('Location: ' . ($SESSION->getPinResetBaseUrl($divisionUrl) ?? '?m='));
    die;
}

if (defined('USERPANEL_SETUPMODE')) {
    function module_setup()
    {
        global $SMARTY,$LMS;
        $SMARTY->assign('logouturl', ConfigHelper::getConfig('userpanel.logout_url'));
        $SMARTY->display('module:logout:setup.html');
    }

    function module_submit_setup()
    {
        global $SMARTY, $DB, $SESSION;
        $DB->Execute('UPDATE uiconfig SET value = ? WHERE section = \'userpanel\' AND var = \'logout_url\'', array($_POST['logouturl']));
        $SESSION->redirect('?m=userpanel&module=logout');
    }
}
