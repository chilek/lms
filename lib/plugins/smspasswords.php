<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class lms_smspasswords_plugin
{
    private $lms;
    private $authenticated = false;

    public function __construct($LMS)
    {
        $this->lms = $LMS;
    }

    public function access_table_init($vars)
    {
        $access = AccessRights::getInstance();

        $access->insertPermission(
            new Permission('onetime_passwords', trans('SMS one-time passwords')),
            AccessRights::FIRST_FORBIDDEN_PERMISSION
        );

        return $vars;
    }

    public function send_new_password($phone)
    {
        global $SMARTY;

        $LMS = $this->lms;
        $SESSION = $LMS->AUTH->SESSION;

        $retries = 3;
        $smspassword = strval(random_int(10000000, 99999999));
        $LMS->SendSMS($phone, trans('Your one-time password is $a', $smspassword));
        $SESSION->save('session_smspassword', $smspassword);
        $SESSION->save('session_retries', $retries);
        $SMARTY->assign('target', '?' . $_SERVER['QUERY_STRING']);
        $SMARTY->assign('retries', $retries);
        $SMARTY->display('smspassword.html');
    }

    public function module_load_before($vars)
    {
        global $SMARTY;

        $LMS = $this->lms;
        $SESSION = $LMS->AUTH->SESSION;
        $SESSION->restore('session_smsauthenticated', $this->authenticated);

        //$this->authenticated = true;
        if (!$this->authenticated) {
            $module = $vars['module'];
            $SESSION->restore('session_retries', $retries);
            if (isset($_POST['smspasswordform']['passwd'])) {
                $SESSION->restore('session_smspassword', $smspassword);
                $passwd = $_POST['smspasswordform']['passwd'];
                if ($passwd == $smspassword) {
                    $SESSION->save('session_smsauthenticated', true);
                    $SESSION->remove('session_smspassword');
                    $SESSION->remove('session_retries');
                    $vars['abort'] = false;
                } else {
                    $retries--;
                    if (empty($retries)) {
                        $phone = $LMS->DB->GetOne(
                            'SELECT phone FROM users WHERE id = ?',
                            array(Auth::GetCurrentUser())
                        );
                        $this->send_new_password($phone);
                        $vars['abort'] = true;
                        return $vars;
                    }
                    $SESSION->save('session_retries', $retries);
                    $SMARTY->assign('retries', $retries);
                    $SMARTY->assign('target', $_POST['smspasswordform']['target']);
                    $SMARTY->display('smspassword.html');
                    $vars['abort'] = true;
                }
                return $vars;
            }
            $phone = $LMS->DB->GetOne(
                'SELECT phone FROM users WHERE id = ?',
                array(Auth::GetCurrentUser())
            );
            if (empty($phone) || !ConfigHelper::checkConfig('privileges.onetime_passwords')) {
                $SESSION->save('session_smsauthenticated', true);
                $vars['abort'] = false;
                return $vars;
            }
            $this->send_new_password($phone);
            $vars['abort'] = true;
        } else {
            $vars['abort'] = false;
        }

        return $vars;
    }
}

// Initialize plugin
$lms_smspasswords_plugin = new lms_smspasswords_plugin($LMS);

// Register plugin actions:
$LMS->RegisterHook('module_load_before', array($lms_smspasswords_plugin, 'module_load_before'));
$LMS->RegisterHook('access_table_init', array($lms_smspasswords_plugin, 'access_table_init'));
