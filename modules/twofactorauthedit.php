<?php

use PragmaRX\Google2FA\Google2FA;

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2019 LMS Developers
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

$userid = Auth::GetCurrentUser();
$userinfo = $LMS->GetUserInfo($userid);

if (!$userinfo || $userinfo['deleted']) {
    $SESSION->redirect('?m=userlist');
}

if (isset($_GET['removetrusteddevices'])) {
    $AUTH->removeTrustedDevices($userid, $_GET['deviceid'] ?? null);
    $SESSION->redirect($_SERVER['HTTP_REFERER']);
}

$layout['pagetitle'] = trans('Authentication Modification: $a', $userinfo['login']);

if (isset($_POST['userinfo'])) {
    $postedUserinfo = $_POST['userinfo'];
    $currentPassword = $postedUserinfo['currentpasswd'] ?? null;
    unset($postedUserinfo['currentpasswd']);
    $userinfo = array_merge($userinfo, $postedUserinfo);

    if (!$LMS->checkPassword($currentPassword)) {
        $error['currentpasswd'] = trans('Wrong current password!');
    }

    if ($userinfo['twofactorauth'] == 1) {
        if (strlen($userinfo['twofactorauthsecretkey']) != 16) {
            $error['twofactorauthsecretkey'] = trans('Incorrect secret key format!');
        } else {
            $google2fa = new Google2FA();
            if ($google2fa->removeInvalidChars($userinfo['twofactorauthsecretkey']) != $userinfo['twofactorauthsecretkey']) {
                $error['twofactorauthsecretkey'] = trans('Secret key contains invalid characters!');
            }
        }
    } elseif ($userinfo['twofactorauth'] != -1 && ConfigHelper::checkConfig('phpui.two_factor_auth_required')) {
        $error['twofactorauthdisabled'] = trans('Two factor authentication is required in system configuration!');
    }

    if (!$error) {
        if ($userinfo['twofactorauth'] == -1) {
            $userinfo['twofactorauth'] = 1;
            $google2fa = new Google2FA();
            $userinfo['twofactorauthsecretkey'] = $google2fa->generateSecretKey();
        }

        if ($userinfo['twofactorauth'] && ConfigHelper::checkConfig('phpui.two_factor_auth_required')) {
            $SESSION->save('session_twofactorauthrequiredchange', false);
        }

        $LMS->SetUserAuthentication($userid, $userinfo['twofactorauth'], $userinfo['twofactorauthsecretkey']);

        $SESSION->redirect('?m=twofactorauthinfo');
    }
} else if (ConfigHelper::checkConfig('phpui.two_factor_auth_required') && !$userinfo['twofactorauth']) {
    $error['twofactorauthdisabled'] = trans('Two factor authentication is required in system configuration!');
}

$SMARTY->assign('error', $error);
$SMARTY->assign('userinfo', $userinfo);

$SMARTY->display('twofactorauth/twofactorauthedit.html');
