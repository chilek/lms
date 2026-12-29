<?php

/*
 *  LMS version 1.11-git
 *
 *  (C) Copyright 2001-2015 LMS Developers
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

class Session
{
    public $id;
    private $login;
    private $passwd;
    private $ip;
    private $db;
    private $pin_allowed_characters;
    private $unsecure_pin_validity;
    private $unsecure_pin_allowed_characters;
    public $islogged = false;
    public $isPasswdChangeRequired = false;
    public $error;
    public $info;

    private $SID = null;            // session unique ID
    private $_vdata = array();
    private $_content = array();    // session content array
    private $_updated = false;      // indicates that content has
                                    // been altered
    private $autoupdate = false;    // do automatic update on each
                                    // save() or save_by_ref() ?
    private $GCprob = 10;           // probality (in percent) of
                                    // garbage collector procedure
    private $atime = 0;
    private $timeout;

    private $authcoderequired = '';
    private $authcode = null;
    private $phoneNumbers = array();
    private $smsWait = 0;

    public function __construct(&$DB, $timeout = 600)
    {
        global $LMS, $USERPANEL_AUTH_TYPES;

        $this->db = &$DB;
        $this->pin_allowed_characters = ConfigHelper::getConfig(
            'customers.pin_allowed_characters',
            ConfigHelper::getConfig(
                'phpui.pin_allowed_characters',
                '0123456789'
            )
        );
        $this->unsecure_pin_allowed_characters = ConfigHelper::getConfig('customers.unsecure_pin_allowed_characters', $this->pin_allowed_characters);
        $this->unsecure_pin_validity = intval(ConfigHelper::getConfig(
            'customers.unsecure_pin_validity',
            ConfigHelper::getConfig(
                'phpui.unsecure_pin_validity',
                0,
                true
            ),
            true
        ));
        $this->ip = str_replace('::ffff:', '', $_SERVER['REMOTE_ADDR']);
        $this->timeout = $timeout;

        if (isset($_GET['override'])) {
            $loginform = $_GET['loginform'];
        } elseif (isset($_POST['loginform'])) {
            $loginform = $_POST['loginform'];
        } elseif (isset($_POST['remindform'])) {
            $remindform = $_POST['remindform'];
        }

        if (isset($remindform)) {
            $sms_service = ConfigHelper::getConfig('sms.service', '', true);
            if (($remindform['type'] == 1 && !ConfigHelper::checkConfig('userpanel.mail_credential_reminders'))
                || ($remindform['type'] == 2 && (!ConfigHelper::checkConfig('userpanel.sms_credential_reminders') || empty($sms_service)))) {
                return;
            }

            if (ConfigHelper::getConfig('userpanel.google_recaptcha_sitekey') && !$this->ValidateRecaptchaResponse()) {
                return;
            }

            $reminder_type = intval(ConfigHelper::getConfig('userpanel.reminder_type', USERPANEL_REMINDER_TYPE_SSNTEN));
            switch ($reminder_type) {
                case USERPANEL_REMINDER_TYPE_ID:
                    $customerid = intval($remindform['customerid']);
                    if ($customerid <= 0) {
                        return;
                    }
                    $base_where = ' AND c.id = ?';
                    $params = array($customerid);
                    break;

                case USERPANEL_REMINDER_TYPE_SSNTEN:
                default:
                    $ten = preg_replace('/[^a-z0-9]/i', '', $remindform['ten']);
                    $params = array($ten, $ten);
                    $base_where = ' AND ((c.ten <> \'\' AND REPLACE(REPLACE(c.ten, \'-\', \'\'), \' \', \'\') = ?)
                                    OR (c.ssn <> \'\' AND c.ssn = ?))';
                    break;
            }
            switch ($remindform['type']) {
                case 1:
                    if (!check_email($remindform['email'])) {
                        return;
                    }
                    $join = 'JOIN customercontacts cc ON cc.customerid = c.id';
                    $where = ' AND cc.contact = ? AND cc.type & ? = ?';
                    $params = array_merge(
                        $params,
                        array(
                            $remindform['email'],
                            CONTACT_EMAIL | CONTACT_DISABLED,
                            CONTACT_EMAIL,
                        )
                    );
                    break;
                case 2:
                    $phone = preg_replace('/[\s\-]/', '', $remindform['phone']);
                    if (!preg_match('/^[0-9]+$/', $phone)) {
                        return;
                    }
                    $join = 'JOIN customercontacts cc ON cc.customerid = c.id';
                    $where = ' AND REPLACE(REPLACE(cc.contact, \'-\', \'\'), \' \', \'\') = ? AND cc.type & ? = ?';
                    $params = array_merge(
                        $params,
                        array(
                            $phone,
                            CONTACT_MOBILE | CONTACT_DISABLED,
                            CONTACT_MOBILE,
                        )
                    );
                    break;
                default:
                    return;
            }

            $allowed_customer_status = $this->getAllowedCustomerStatus();

            $auth_type = intval(ConfigHelper::getConfig('userpanel.auth_type', USERPANEL_AUTH_TYPE_ID_PIN));
            if ($auth_type == USERPANEL_AUTH_TYPE_EXTID_PIN) {
                $auth_options = array();
                foreach ($USERPANEL_AUTH_TYPES[USERPANEL_AUTH_TYPE_EXTID_PIN]['options'] as $option) {
                    $auth_options[$option['name']] = ConfigHelper::getConfig('userpanel.' . $option['name'], '');
                }
                $service_provider_id = intval($auth_options['authentication_customer_extid_service_provider_id']);
            }

            $customers = $this->db->GetAll(
                'SELECT
                    c.id,
                    cc.contact,
                    e.extid,
                    d.userpanel_url
                FROM customers c
                LEFT JOIN divisions d ON d.id = c.divisionid
                ' . $join . "
                LEFT JOIN customerextids e ON e.customerid = c.id AND e.serviceproviderid "
                    . ($auth_type != USERPANEL_AUTH_TYPE_EXTID_PIN || empty($service_provider_id) ? ' IS NULL' : ' = ' . $service_provider_id) .
                " WHERE c.deleted = 0
                  " . $base_where
                    . (isset($allowed_customer_status) ? ' AND c.status IN (' . implode(', ', $allowed_customer_status) . ')' : '')
                    . $where
                . ' ORDER BY (CASE WHEN d.userpanel_url IS NULL THEN 2 ELSE 1 END)',
                $params
            );

            if (empty($customers)) {
                if ($remindform['type'] != 2 || !$this->isCredentialReminderSmsRefused(null)) {
                    $this->error = trans('If the provided data is correct, credential reminder has been sent.');
                }
                return;
            }

            $userpanel_url = 'http' . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on' ? 's' : '') . '://'
                . $_SERVER['HTTP_HOST']
                . substr($_SERVER['REQUEST_URI'], 0, strrpos($_SERVER['REQUEST_URI'], '/') + 1);
            $userpanel_url = Utils::trimUrl($userpanel_url);

            $customer_matched = false;
            foreach ($customers as $customer) {
                if (empty($customer['userpanel_url'])) {
                    $customer_matched = true;
                    break;
                } else {
                    $customer_userpanel_url = Utils::trimUrl($customer['userpanel_url']);
                    if ($customer_userpanel_url == $userpanel_url) {
                        $customer_matched = true;
                        break;
                    }
                }
            }

            if (!$customer_matched) {
                $customer = reset($customers);
            }

            $pinResetUrl = $this->getPinResetBaseUrl($customer['userpanel_url']);
            if ($pinResetUrl === null) {
                writesyslog('Credential reminder has not been sent: configure an HTTPS userpanel URL', LOG_ERR);
                $this->error = trans('If the provided data is correct, credential reminder has been sent.');
                return;
            }

            if ($remindform['type'] == 2 && $this->isCredentialReminderSmsRefused($customer['id'])) {
                return;
            }

            if ($remindform['type'] == 1) {
                $subject = ConfigHelper::getConfig('userpanel.reminder_mail_subject');
                $body = ConfigHelper::getConfig('userpanel.reminder_mail_body', "ID: %id\n%link");
            } else {
                $body = ConfigHelper::getConfig('userpanel.reminder_sms_body', 'ID: %id %link');
            }

            $pinResetToken = $this->createPinResetToken($customer['id']);
            if ($pinResetToken === null) {
                $this->error = trans('If the provided data is correct, credential reminder has been sent.');
                return;
            }

            $pinResetLink = $pinResetUrl . (str_contains($pinResetUrl, '?') ? '&' : '?') . 'pinreset=' . $pinResetToken;
            if (strpos($body, '%link') === false && strpos($body, '%pin') === false) {
                $body .= ($remindform['type'] == 1 ? "\n" : ' ') . '%link';
            }

            $body = str_replace(
                array(
                    '%id',
                    '%pin',
                    '%link',
                    '%extid',
                    '%login',
                ),
                array(
                    $customer['id'],
                    $pinResetLink,
                    $pinResetLink,
                    $customer['extid'],
                    $customer['id'],
                ),
                $body
            );
            if ($remindform['type'] == 1) {
                $LMS->SendMail(
                    $customer['contact'],
                    array('From' => '<' . ConfigHelper::getConfig('userpanel.reminder_mail_sender') . '>',
                        'To' => '<' . $customer['contact'] . '>',
                        'Subject' => $subject),
                    $body
                );
            } else {
                $sms_options = $LMS->getCustomerSMSOptions();

                $LMS->SendSMS($phone, $body, null, $sms_options ?? null);
            }
            $this->error = trans('If the provided data is correct, credential reminder has been sent.');
            return;
        }

        if (isset($_COOKIE['USID'])) {
            $this->_restoreSession();
            $this->restore('session_login', $this->login);
            $this->restore('session_authcoderequired', $this->authcoderequired);
            $this->restore('session_id', $this->id);
            $this->restore('session_authcode', $session_authcode);
        }

        if (!empty($loginform['backtologinform'])) {
            $this->authcoderequired = '';
            $this->login = null;
            $this->id = null;
            $this->remove('session_authcode');
            $this->remove('session_login');
            $this->remove('session_authcoderequired');
            $this->remove('session_id');
        }

        if ($this->login && !$this->authcoderequired) {
            $this->islogged = true;
        } elseif (isset($loginform)) {
            if ($this->authcoderequired && $this->id) {
                if (!empty($loginform['phone-number'])) {
                    $authinfo = $this->GetCustomerAuthInfo($this->id);

                    $this->islogged = false;

                    $authinfo = $this->GetCustomerAuthInfo($this->id);

                    switch ($this->authcoderequired) {
                        case 'sms':
                            $phones = explode(',', $authinfo['phones']);

                            $maskedPhoneNumber = $loginform['phone-number'];

                            $phone = null;
                            foreach ($phones as $phoneNumber) {
                                if ($maskedPhoneNumber == Utils::maskPhoneNumber($phoneNumber)) {
                                    $phone = $phoneNumber;
                                    break;
                                }
                            }

                            if (isset($phone)) {
                                $smsLimit = $this->checkSmsLimits(USERPANEL_SMS_TYPE_AUTHCODE, $this->id);
                                if (!$smsLimit['allowed']) {
                                    $this->close();

                                    header('Content-Type: application/json');
                                    die(json_encode([
                                        'wait' => $smsLimit['wait'],
                                    ]));
                                }

                                $authcode = random_int(100000, 999999);
                                $this->save('session_authcode_attempts', 0);
                                $this->save('session_authcode', $authcode);
                                $this->save('session_authcode_dt', time());

                                $sms_options = $LMS->getCustomerSMSOptions();

                                $LMS->SendSMS(
                                    $phone,
                                    trans('Your one-time password is: $a', $authcode),
                                    null,
                                    $sms_options ?? null
                                );

                                $this->close();

                                header('Content-Type: application/json');
                                die(json_encode(array(
                                    'info' => trans('Your one-time password has been sent via SMS to your phone number $a.', $maskedPhoneNumber),
                                )));
                            }
                            break;
                        case 'email':
                            break;
                    }
                } elseif (empty($loginform['authcode'])) {
                    $this->authcoderequired = '';
                    $this->login = null;
                    $this->id = null;
                    $this->remove('session_authcode');
                    $this->remove('session_login');
                    $this->remove('session_authcoderequired');
                    $this->remove('session_id');
                } else {
                    writesyslog('Login attempt (using authentication code) by customer ID: ' . $this->id, LOG_INFO);

                    $authinfo = $this->GetCustomerAuthInfo($this->id);
                    $authcode = $loginform['authcode'];
                    $attempts = (int) $this->get('session_authcode_attempts');

                    if ($attempts < 5 && is_string($authcode) && isset($session_authcode)
                        && time() - (int) $this->get('session_authcode_dt') < 300
                        && hash_equals((string) $session_authcode, $authcode)) {
                        $this->islogged = true;
                        $this->isPasswdChangeRequired = $this->unsecure_pin_validity && !preg_match('/^\$[0-9a-z]+\$/', $authinfo['passwd']);
                        $this->authcoderequired = '';

                        $this->login = $this->id;
                        $this->save('session_login', $this->login);

                        $this->save('passwd_change_required', $this->isPasswdChangeRequired);

                        if ($authinfo == null || $authinfo['failedlogindate'] == null) {
                            $authinfo['failedlogindate'] = 0;
                            $authinfo['failedloginip'] = '';
                        }
                        $authinfo['id'] = $this->id;
                        $authinfo['lastlogindate'] = time();
                        $authinfo['lastloginip'] = $this->ip;
                        $authinfo['enabled'] = 3;
                        $this->SetCustomerAuthInfo($authinfo);

                        writesyslog('Customer with ID: ' . $this->id . ' (using authentication code) logged in.', LOG_INFO);

                        $this->remove('session_authcode');
                        $this->remove('session_authcode_dt');
                    } else {
                        $this->save('session_authcode_attempts', min($attempts + 1, 5));
                        $this->error = trans('Incorrect one-time password!');

                        writesyslog('Bad authentication code for customer with ID: ' . $this->id, LOG_WARNING);
                    }
                }
            } elseif (isset($loginform['login'])) {
                $this->login = trim($loginform['login']);
                $this->passwd = trim($loginform['pwd']);
                $this->atime = time();

                $authdata = null;
                if (isset($loginform) && ConfigHelper::getConfig('userpanel.google_recaptcha_sitekey')) {
                    if ($this->passwd && $this->ValidateRecaptchaResponse()) {
                        $authdata = $this->VerifyPassword();
                    }
                } elseif ($this->passwd) {
                    $authdata = $this->VerifyPassword();
                }

                if ($authdata != null) {
                    $authinfo = $this->GetCustomerAuthInfo($authdata['id']);
                    if ($authinfo != null && isset($authinfo['enabled'])
                        && $authinfo['enabled'] == 0
                        && time() - $authinfo['failedlogindate'] < 600) {
                        $authdata['passwd'] = null;
                        $this->error = trans('Access is temporarily blocked. Please try again in 10 minutes.');
                    } else {
                        if ($authdata['passwd'] != null) {
                            $this->islogged = true;
                            $this->isPasswdChangeRequired = $this->unsecure_pin_validity && !preg_match('/^\$[0-9a-z]+\$/', $authdata['passwd']);
                            $this->id = $authdata['id'];
                            $this->authcoderequired = ConfigHelper::getConfig('userpanel.twofactor_auth_type', '', true);

                            if ($this->id) {
                                if (isset($_COOKIE['USID'])) {
                                    $this->_restoreSession();
                                    if ($this->id != $authdata['id']) {
                                        $this->islogged = false;
                                        $this->_destroySession();
                                        if (empty($this->error)) {
                                            $this->error = trans('Access denied!');
                                        }
                                        return;
                                    }
                                }
                                if (empty($this->_vdata)) {
                                    $this->_createSession();
                                }

                                if (random_int(1, 100) <= $this->GCprob) {
                                    $this->_garbageCollector();
                                }

                                $authinfo = $this->GetCustomerAuthInfo($this->id);

                                $this->save('session_id', $this->id);

                                if ($this->authcoderequired) {
                                    $this->islogged = false;

                                    $authinfo = $this->GetCustomerAuthInfo($this->id);

                                    switch ($this->authcoderequired) {
                                        case 'sms':
                                            $sms_service = ConfigHelper::getConfig('sms.service', '', true);
                                            if (empty($sms_service)) {
                                                $this->error = trans('SMS sending service is not configured!');
                                            } else {
                                                if (empty($authinfo['phones'])) {
                                                    $this->error = trans('You dont\'t have any phone numbers assigned to your account!');
                                                } else {
                                                    $phones = explode(',', $authinfo['phones']);
                                                    if (count($phones) == 1) {
                                                        $smsLimit = $this->checkSmsLimits(USERPANEL_SMS_TYPE_AUTHCODE, $this->id);
                                                        if (!$smsLimit['allowed']) {
                                                            $this->smsWait = $smsLimit['wait'];
                                                        } else {
                                                            $authcode = random_int(100000, 999999);
                                                            $this->save('session_authcode_attempts', 0);
                                                            $this->save('session_authcode', $authcode);
                                                            $this->save('session_authcode_dt', time());

                                                            $sms_options = $LMS->getCustomerSMSOptions();

                                                            $phone = reset($phones);
                                                            $LMS->SendSMS(
                                                                $phone,
                                                                trans('Your one-time password is: $a', $authcode),
                                                                null,
                                                                $sms_options ?? null
                                                            );

                                                            $this->info = trans('Your one-time password has been sent via SMS to your phone number $a.', Utils::maskPhoneNumber($phone));
                                                        }
                                                    } else {
                                                        foreach ($phones as &$phone) {
                                                            $phone = Utils::maskPhoneNumber($phone);
                                                        }
                                                        unset($phone);
                                                        $this->phoneNumbers = $phones;
                                                    }
                                                }
                                            }
                                            break;
                                        case 'email':
                                            break;
                                    }
                                } else {
                                    $this->save('session_login', $this->login);

                                    $this->save('passwd_change_required', $this->isPasswdChangeRequired);

                                    if ($authinfo == null || $authinfo['failedlogindate'] == null) {
                                        $authinfo['failedlogindate'] = 0;
                                        $authinfo['failedloginip'] = '';
                                    }
                                    $authinfo['id'] = $this->id;
                                    $authinfo['lastlogindate'] = time();
                                    $authinfo['lastloginip'] = $this->ip;
                                    $authinfo['enabled'] = 3;
                                    $this->SetCustomerAuthInfo($authinfo);

                                    writesyslog('Customer with ID: ' . $this->id . ' logged in.', LOG_INFO);
                                }
                            }
                        } elseif (empty($this->error)) {
                            $this->error = trans('Access denied!');

                            if (empty($authinfo) || !isset($authinfo['lastlogindate'])) {
                                $authinfo['lastlogindate'] = 0;
                                $authinfo['lastloginip'] = '';
                            }

                            if (!isset($authinfo['failedlogindate'])) {
                                $authinfo['failedlogindate'] = 0;
                            }

                            if (time() - $authinfo['failedlogindate'] < 600) {
                                if (isset($authinfo['enabled']) && $authinfo['enabled'] > 0) {
                                    $authinfo['enabled'] -= 1;
                                }
                            } else {
                                $authinfo['enabled'] = 2;
                            }

                            $authinfo['failedlogindate'] = time();
                            $authinfo['failedloginip'] = $this->ip;

                            $this->SetCustomerAuthInfo($authinfo);

                            writesyslog('Bad password for customer ID: ' . $authdata['id'], LOG_WARNING);
                        }
                    }
                } else {
                    $this->islogged = false;

                    writesyslog('Customer with login: ' . $this->login . ' access denied.', LOG_INFO);

                    if (empty($this->error)) {
                        $this->error = trans('Access denied!');
                    }
                }
            }
        }

        if (($this->login || !isset($loginform)) && empty($this->authcoderequired) && isset($_COOKIE['USID'])) {
            if (!isset($this->_vdata['REMOTE_ADDR']) || $this->_vdata['REMOTE_ADDR'] != $this->ip) {
                $this->islogged = false;
                writesyslog(
                    "Session ip address does not match to web browser ip address. Customer ID: " . $this->login,
                    LOG_WARNING
                );
                $this->LogOut();

                return;
            } elseif ($this->get('session_login') && !empty($this->id)) {
                $this->islogged = true;
                $this->isPasswdChangeRequired = $this->get('passwd_change_required');
            }
        }

        $this->save('session_authcoderequired', $this->authcoderequired);
    }

    public function getPostToken()
    {
        return $this->SID ? hash_hmac('sha256', 'userpanel-csrf', $this->SID) : null;
    }

    public function validatePostToken()
    {
        $token = $this->getPostToken();
        return $_SERVER['REQUEST_METHOD'] === 'POST' && is_string($token) && is_string($_POST['csrf_token'] ?? null)
            && hash_equals($token, $_POST['csrf_token']);
    }

    public function save($variable, $content)
    {
        $this->_content[$variable] = $content;

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function save_by_ref($variable, &$content)
    {
        $this->_content[$variable] =& $content;

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function restore($variable, &$content)
    {
        $content = $this->_content[$variable] ?? null;
    }

    public function get($variable)
    {
        return $this->_content[$variable] ?? null;
    }

    public function remove($variable)
    {
        if (isset($this->_content[$variable])) {
            unset($this->_content[$variable]);
        } else {
            return false;
        }
        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
        return true;
    }

    public function is_set($variable)
    {
        return isset($this->_content[$variable]);
    }

    private function _garbageCollector()
    {
        // deleting sessions with timeout exceeded
        $this->db->Execute('DELETE FROM up_sessions WHERE atime < ?NOW? - ? AND mtime < ?NOW? - ?', array($this->timeout, $this->timeout));

        return true;
    }

    private function makeVData()
    {
        foreach (array('REMOTE_ADDR', 'REMOTE_HOST', 'HTTP_USER_AGENT', 'HTTP_VIA', 'HTTP_X_FORWARDED_FOR', 'SERVER_NAME', 'SERVER_PORT') as $vkey) {
            if (isset($_SERVER[$vkey])) {
                $vdata[$vkey] = $_SERVER[$vkey];
            }
        }
        return $vdata ?? null;
    }

    public function close()
    {
        $this->_saveSession();
        $this->SID = null;
        $this->_content = array();
    }

    public function redirect($location)
    {
        $this->close();
        header('Location: ' . $location);
        die;
    }

    public function finish()
    {
        $this->_destroySession();
    }

    private function makeSID()
    {
        return bin2hex(random_bytes(32));
    }

    private function _setUSIDCookie($value)
    {
        // Flags match lib/Session::_setSIDCookie(). An empty value still
        // deletes the cookie (PHP sends Expires in the past and Max-Age=0).
        setcookie('USID', $value, array(
            'httponly' => true,
            'secure' => Utils::isSecureConnection(),
            'samesite' => 'Lax',
        ));
    }

    private function _createSession()
    {
        $this->SID = $this->makeSID();
        $this->_vdata = $this->makeVData();
        $this->_content = array();
        $this->atime = $now = time();
        $this->db->Execute(
            'INSERT INTO up_sessions (id, customerid, ctime, mtime, atime, vdata, content) VALUES (?, ?, ?, ?, ?, ?, ?)',
            array(
                $this->SID,
                $this->id,
                $now,
                $now,
                $now,
                serialize($this->_vdata),
                serialize($this->_content),
            )
        );
        $this->_setUSIDCookie($this->SID);
    }

    private function _restoreSession()
    {
        $this->SID = $_COOKIE['USID'];

        $row = $this->db->GetRow('SELECT * FROM up_sessions WHERE id = ?', array($this->SID));

        $now = time();

        $vdata = $this->makeVData();

        if ($row && serialize($vdata) == $row['vdata']) {
            if (($row['mtime'] < $now - $this->timeout) && ($row['atime'] < $now - $this->timeout)) {
                $this->_destroySession();
            } else {
                $content = is_string($row['content'])
                    ? @unserialize($row['content'], ['allowed_classes' => false]) : false;
                if (!is_array($content)) {
                    $this->_destroySession();
                    return;
                }
                $this->db->Execute('UPDATE up_sessions SET atime = ? WHERE id = ?', array($now, $this->SID));
                $this->id = $row['customerid'];
                $this->_vdata = $vdata;
                $this->_content = $content;
                $this->atime = $now;
            }
        } elseif ($row) {
            $this->_destroySession();
        }
    }

    private function _saveSession()
    {
        if ($this->SID && ($this->autoupdate || $this->_updated)) {
            $this->db->Execute(
                'UPDATE up_sessions SET content = ?, mtime = ?NOW? WHERE id = ?',
                array(
                    serialize($this->_content),
                    $this->SID,
                )
            );
        }
    }

    private function _destroySession()
    {
        $this->db->Execute('DELETE FROM up_sessions WHERE id = ?', array($this->SID));
        $this->_content = array();
        $this->SID = null;
        $this->_setUSIDCookie('');
    }

    private function ValidateRecaptchaResponse()
    {
        if (!isset($_POST['g-recaptcha-response'])) {
            return false;
        }

        if (!function_exists('curl_init')) {
            die('PHP cURL extension is not installed!');
        }

        $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');

        $post_fields = array(
            'secret' => urlencode(ConfigHelper::getConfig('userpanel.google_recaptcha_secret')),
            'response' => urlencode($_POST['g-recaptcha-response']),
            'ip' => $this->ip,
        );

        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($post_fields),
        ));

        $res = curl_exec($ch);
        curl_close($ch);
        if ($res !== false && ($res = json_decode($res, true)) !== null && $res['success']) {
            return true;
        }

        return false;
    }

    public function _postinit()
    {
        return true;
    }

    public function invalidateOtherSessions()
    {
        if (empty($this->id)) {
            return false;
        }

        if (is_string($this->SID) && $this->SID !== '') {
            return $this->db->Execute(
                'DELETE FROM up_sessions WHERE customerid = ? AND id <> ?',
                array($this->id, $this->SID)
            );
        }

        return $this->db->Execute('DELETE FROM up_sessions WHERE customerid = ?', array($this->id));
    }

    public function LogOut()
    {
        if ($this->islogged) {
            $this->_destroySession();
        }
        unset($this->id);
    }

    public function TimeOut($timeout = 600)
    {
        if (time() - $this->atime > $timeout) {
            $this->error = trans('Idle time limit exceeded ($a sec.)', $timeout);
            return false;
        } else {
            return true;
        }
    }

    private function validPIN($currentPin = null)
    {
        if (!ConfigHelper::checkConfig('userpanel.pin_validation')) {
            return true;
        }

        $string = $this->passwd;

        if ($this->unsecure_pin_allowed_characters != $this->pin_allowed_characters) {
            if (empty($currentPin)) {
                $pin_allowed_characters = $this->pin_allowed_characters;
            } else {
                if (preg_match('/^\$[0-9a-z]+\$/', $currentPin)) {
                    $pin_allowed_characters = $this->pin_allowed_characters;
                } else {
                    $pin_allowed_characters = $this->unsecure_pin_allowed_characters;
                }
            }
        } else {
            $pin_allowed_characters = $this->pin_allowed_characters;
        }

        for ($i = 0; $i < strlen($pin_allowed_characters); $i++) {
            $string = str_replace($pin_allowed_characters[$i], '', $string);
        }

        return !strlen($string);
    }

    public static function matchesPIN($stored, $submitted)
    {
        if (!is_string($submitted)) {
            return false;
        }
        if (preg_match('/^\$[0-9a-z]+\$/i', $stored)) {
            return password_verify($submitted, $stored);
        }
        if (preg_match('/^[0-9a-f]{32}$/iD', $stored)) {
            return hash_equals(strtolower($stored), md5($submitted));
        }
        return hash_equals((string) $stored, $submitted);
    }

    private function checkPIN($passwd, $passwdlastchange)
    {
        if ($this->unsecure_pin_validity && !preg_match('/^\$[0-9a-z]+\$|^[0-9a-f]{32}$/iD', $passwd)
            && time() - $passwdlastchange >= $this->unsecure_pin_validity) {
            $this->error = trans('PIN is expired - use credential reminder form!');
            return false;
        }

        return self::matchesPIN($passwd, $this->passwd);
    }

    private function getAllowedCustomerStatus()
    {
        $allowed_customer_status =
            Utils::determineAllowedCustomerStatus(ConfigHelper::getConfig('userpanel.allowed_customer_status', ''), -1);
        if ($allowed_customer_status === -1) {
            $allowed_customer_status = null;
        }
        return $allowed_customer_status;
    }

    private function GetCustomerIDByPhoneAndPIN()
    {
        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $authinfo['id'] = $this->db->GetOne(
            'SELECT c.id FROM customers c, customercontacts cc
            WHERE customerid = c.id
                AND contact = ? AND cc.type < ?
                AND deleted = 0
                ' . (isset($allowed_customer_status) ? ' AND c.status IN (' . implode(', ', $allowed_customer_status) . ')' : '') . '
                LIMIT 1',
            array(
                $this->login,
                CONTACT_EMAIL,
            )
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT pin, pinlastchange
            FROM customers
            WHERE id = ?',
            array(
                $authinfo['id'],
            )
        );

        if (!$this->validPIN($customer['pin'])) {
            return null;
        }

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerIDByIDAndPIN()
    {
        if (!preg_match('/^[0-9]+$/', $this->login)) {
            return null;
        }

        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $authinfo['id'] = $this->db->GetOne(
            'SELECT id FROM customers
            WHERE id = ?
                AND deleted = 0
                ' . (isset($allowed_customer_status) ? ' AND status IN (' . implode(', ', $allowed_customer_status) . ')' : ''),
            array(
                $this->login,
            )
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT pin, pinlastchange
            FROM customers
            WHERE id = ?',
            array(
                $this->login,
            )
        );

        if (!$this->validPIN($customer['pin'])) {
            return null;
        }

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerIDByDocumentAndPIN()
    {
        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $authinfo['id'] = $this->db->GetOne(
            'SELECT c.id FROM customers c
            JOIN documents d ON d.customerid = c.id
            WHERE fullnumber = ?
                AND deleted = 0
                ' . (isset($allowed_customer_status) ? ' AND c.status IN (' . implode(', ', $allowed_customer_status) . ')' : ''),
            array($this->login)
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT pin, pinlastchange
            FROM customers
            WHERE id = ?',
            array(
                $authinfo['id']
            )
        );

        if (!$this->validPIN($customer['pin'])) {
            return null;
        }

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerIDByEmailAndPIN()
    {
        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $authinfo['id'] = $this->db->GetOne(
            'SELECT c.id FROM customers c, customercontacts cc
            WHERE cc.customerid = c.id
                AND contact = ?
                    AND cc.type & ? > 0
                    AND deleted = 0
                    ' . (isset($allowed_customer_status) ? ' AND c.status IN (' . implode(', ', $allowed_customer_status) . ')' : '') . '
                LIMIT 1',
            array(
                $this->login,
                CONTACT_EMAIL | CONTACT_INVOICES | CONTACT_NOTIFICATIONS,
            )
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT pin, pinlastchange
            FROM customers
            WHERE id = ?',
            array(
                $authinfo['id'],
            )
        );

        if (!$this->validPIN($customer['pin'])) {
            return null;
        }

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerIDByNodeNameAndPassword()
    {
        if (!preg_match('/^[_a-z0-9-.]+$/i', $this->passwd) || !preg_match('/^[_a-z0-9-.]+$/i', $this->login)) {
            return null;
        }

        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $authinfo['id'] = $this->db->GetOne(
            'SELECT n.ownerid FROM nodes n
            JOIN customers c ON c.id = n.ownerid
            WHERE n.name = ?
                ' . (isset($allowed_customer_status) ? ' AND c.status IN (' . implode(', ', $allowed_customer_status) . ')' : ''),
            array(
                $this->login,
            )
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT n.passwd AS pin, pinlastchange
            FROM customers c
            JOIN nodes n ON c.id = n.ownerid
            WHERE n.name = ?',
            array(
                $this->login,
            )
        );

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerIDBySsnTenAndPIN()
    {
        $ssnten = preg_replace('/[\-\s]/', '', $this->login);

        if (!strlen($ssnten)) {
            return null;
        }

        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $authinfo['id'] = $this->db->GetOne(
            "SELECT id FROM customers
            WHERE deleted = 0
                AND (REPLACE(REPLACE(ssn, '-', ''), ' ', '') = ? OR REPLACE(REPLACE(ten, '-', ''), ' ', '') = ?)
                " . (isset($allowed_customer_status) ? ' AND status IN (' . implode(', ', $allowed_customer_status) . ')' : '') . "
            LIMIT 1",
            array($ssnten, $ssnten)
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT pin, pinlastchange
            FROM customers
            WHERE id = ?',
            array(
                $authinfo['id'],
            )
        );

        if (!$this->validPIN($customer['pin'])) {
            return null;
        }

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerIDByExtIDAndPIN()
    {
        $allowed_customer_status = $this->getAllowedCustomerStatus();

        $customer_extid_service_provider_id = intval(ConfigHelper::getConfig('userpanel.authentication_customer_extid_service_provider_id', ''));
        $authinfo['id'] = $this->db->GetOne(
            'SELECT
                c.id
            FROM customers c
            JOIN customerextids e ON e.customerid = c.id
            WHERE c.deleted = 0
                AND e.extid = ?
                AND e.serviceproviderid ' . (empty($customer_extid_service_provider_id) ? ' IS NULL' : ' = ' . $customer_extid_service_provider_id) . '
                ' . (isset($allowed_customer_status) ? ' AND c.status IN (' . implode(', ', $allowed_customer_status) . ')' : '') . '
                LIMIT 1',
            array(
                $this->login,
            )
        );

        if (empty($authinfo['id'])) {
            return null;
        }

        $customer = $this->db->GetRow(
            'SELECT pin, pinlastchange
            FROM customers
            WHERE id = ?',
            array(
                $authinfo['id'],
            )
        );

        if (!$this->validPIN($customer['pin'])) {
            return null;
        }

        if ($this->checkPIN($customer['pin'], $customer['pinlastchange'])) {
            $authinfo['passwd'] = $customer['pin'];
        } else {
            $authinfo['passwd'] = null;
        }

        return $authinfo;
    }

    private function GetCustomerAuthInfo($customerid)
    {
        return $this->db->GetRow(
            'SELECT
                c.id AS id,
                c.pin AS passwd,
                c.pinlastchange,
                lastlogindate,
                lastloginip,
                failedlogindate,
                failedloginip,
                enabled,
                m.emails,
                p.phones,
                up_customers.id AS lastlogininfo
            FROM customers c
            LEFT JOIN up_customers ON up_customers.customerid = c.id
            LEFT JOIN (
                SELECT
                    customercontacts.customerid,
                    ' . $this->db->GroupConcat('customercontacts.contact') . ' AS emails
                FROM customercontacts
                WHERE (customercontacts.type & ?) = ?
                GROUP BY customercontacts.customerid
            ) m ON m.customerid = c.id
            LEFT JOIN (
                SELECT
                    customercontacts.customerid,
                    ' . $this->db->GroupConcat('customercontacts.contact') . ' AS phones
                FROM customercontacts
                WHERE (customercontacts.type & ?) = ?
                GROUP BY customercontacts.customerid
            ) p ON p.customerid = c.id
            WHERE c.id = ?',
            array(
                CONTACT_EMAIL | CONTACT_NOTIFICATIONS | CONTACT_DISABLED,
                CONTACT_EMAIL | CONTACT_NOTIFICATIONS,
                CONTACT_MOBILE | CONTACT_NOTIFICATIONS | CONTACT_DISABLED,
                CONTACT_MOBILE | CONTACT_NOTIFICATIONS,
                $customerid,
            )
        );
    }

    private function SetCustomerAuthInfo($authinfo)
    {
        $actauthinfo = $this->GetCustomerAuthInfo($authinfo['id']);
        if (!empty($actauthinfo['lastlogininfo'])) {
            $this->db->Execute(
                'UPDATE up_customers
                    SET lastlogindate = ?, lastloginip = ?, failedlogindate = ?, failedloginip = ?, enabled = ? WHERE customerid = ?',
                array(
                    $authinfo['lastlogindate'],
                    $authinfo['lastloginip'],
                    $authinfo['failedlogindate'],
                    $authinfo['failedloginip'],
                    $authinfo['enabled'],
                    $authinfo['id'],
                )
            );
        } else {
            $this->db->Execute(
                'INSERT INTO up_customers (customerid, lastlogindate, lastloginip, failedlogindate, failedloginip, enabled) VALUES (?, ?, ?, ?, ?, ?)',
                array(
                    $authinfo['id'],
                    $authinfo['lastlogindate'],
                    $authinfo['lastloginip'],
                    $authinfo['failedlogindate'],
                    $authinfo['failedloginip'],
                    $authinfo['enabled'],
                )
            );
        }

        $this->db->Execute(
            'UPDATE customers
                SET pinlastchange = ?
            WHERE id = ?',
            array(
                empty($authinfo['pinlastchange']) ? 0 : $authinfo['pinlastchange'],
                $authinfo['id'],
            )
        );
    }

    public function VerifyPassword()
    {
        if (empty($this->login)) {
            $this->error = trans('Please login.');
            return null;
        }

        switch (ConfigHelper::getConfig('userpanel.auth_type', USERPANEL_AUTH_TYPE_ID_PIN)) {
            case USERPANEL_AUTH_TYPE_ID_PIN:
                $authinfo = $this->GetCustomerIDByIDAndPIN();
                break;
            case USERPANEL_AUTH_TYPE_PHONE_PIN:
                $authinfo = $this->GetCustomerIDByPhoneAndPIN();
                break;
            case USERPANEL_AUTH_TYPE_DOCUMENT_PIN:
                $authinfo = $this->GetCustomerIDByDocumentAndPIN();
                break;
            case USERPANEL_AUTH_TYPE_EMAIL_PIN:
                $authinfo = $this->GetCustomerIDByEmailAndPIN();
                break;
            case USERPANEL_AUTH_TYPE_PPPOE_LOGIN_PASSWORD:
                $authinfo = $this->GetCustomerIDByNodeNameAndPassword();
                break;
            case USERPANEL_AUTH_TYPE_TEN_SSN_PIN:
                $authinfo = $this->GetCustomerIDBySsnTenAndPIN();
                break;
            case USERPANEL_AUTH_TYPE_EXTID_PIN:
                $authinfo = $this->GetCustomerIDByExtIDAndPIN();
                break;
        }

        if (!empty($authinfo) && isset($authinfo['id'])) {
            return $authinfo;
        } else {
            return null;
        }
    }

    private function getSmsLimitWait($where, array $params, $limit, $window, $now)
    {
        $dt = $this->db->GetOne(
            'SELECT dt FROM up_sms_attempts
            WHERE ' . $where . ' AND dt > ' . ($now - $window) . '
            ORDER BY dt DESC
            LIMIT 1 OFFSET ' . ($limit - 1),
            $params
        );

        return empty($dt) ? 0 : $dt + $window - $now;
    }

    public function checkSmsLimits($type, $customerId = null, int $quantity = 1)
    {
        $unavailable = ['allowed' => false, 'wait' => 60, 'ipWait' => 0];
        $db = $this->db;
        if ($quantity < 1 || $db->BeginTrans() === false) {
            return $unavailable;
        }

        $locked = false;
        $committed = false;
        try {
            // Reserve quota before handing any message to the SMS provider.
            $lock = $db->LockByHandle(LOCK_USERPANEL_SMS);
            $locked = $db->GetDbType() === LMSDB::POSTGRESQL ? $lock !== false : (int) $lock === 1;
            if (!$locked) {
                return $unavailable;
            }

            $errorCount = count($db->GetErrors());
            $result = $this->reserveSmsQuota($type, $customerId, $quantity);
            if ($result === null || count($db->GetErrors()) !== $errorCount || $db->CommitTrans() === false) {
                return $unavailable;
            }
            $committed = true;
            return $result;
        } catch (mysqli_sql_exception $e) {
            return $unavailable;
        } finally {
            if (!$committed) {
                $db->RollbackTrans();
            }
            if ($locked) {
                $db->UnLockByHandle(LOCK_USERPANEL_SMS);
            }
        }
    }

    private function reserveSmsQuota($type, $customerId, int $quantity)
    {
        $now = time();
        $window = intval(ConfigHelper::getConfig('userpanel.sms_limit_window', 3600));
        $customerLimit = intval(ConfigHelper::getConfig('userpanel.sms_limit_per_customer', 5));
        $ipLimit = intval(ConfigHelper::getConfig('userpanel.sms_limit_per_ip', 10));
        $dailyLimit = intval(ConfigHelper::getConfig('userpanel.sms_daily_limit', 0));
        $minInterval = intval(ConfigHelper::getConfig('userpanel.sms_min_interval', 60));

        $ip = $this->ip;
        if (strpos($ip, ':') !== false && ($binaryIp = inet_pton($ip)) !== false) {
            $ip = inet_ntop(substr($binaryIp, 0, 8) . str_repeat("\0", 8)) . '/64';
        }

        $ipWait = $customerWait = $intervalWait = $dailyWait = 0;

        if ($window > 0 && $ipLimit > 0) {
            $ipWait = ($quantity > $ipLimit
                ? $window
                : $this->getSmsLimitWait('ip = ?', [$ip], $ipLimit - $quantity + 1, $window, $now));
        }

        if (!empty($customerId)) {
            $customerId = intval($customerId);
            if ($window > 0 && $customerLimit > 0) {
                $customerWait = ($quantity > $customerLimit
                    ? $window
                    : $this->getSmsLimitWait('customerid = ?', [$customerId], $customerLimit - $quantity + 1, $window, $now));
            }
            if ($minInterval > 0) {
                $intervalWait = $this->getSmsLimitWait('customerid = ' . $customerId . ' AND type = ?', [$type], 1, $minInterval, $now);
            }
            if ($dailyLimit > 0) {
                $dailyWait = ($quantity > $dailyLimit
                    ? 86400
                    : $this->getSmsLimitWait('customerid IS NOT NULL', [], $dailyLimit - $quantity + 1, 86400, $now));
            }
        }

        $wait = max($ipWait, $customerWait, $intervalWait, $dailyWait);

        if ($wait > 0) {
            if ($dailyWait > 0) {
                writesyslog('Userpanel daily SMS limit (' . $dailyLimit . ') exceeded', LOG_WARNING);
            }
            writesyslog(
                'Userpanel SMS sending refused (type: ' . $type . ', customer ID: ' . (empty($customerId) ? '-' : $customerId)
                    . ', IP: ' . $this->ip . ', wait: ' . $wait . ' s)',
                LOG_WARNING
            );

            return [
                'allowed' => false,
                'wait' => $wait,
                'ipWait' => $ipWait,
            ];
        }

        $args = [$type, $customerId ?: null, $ip, $now];
        if ($this->db->Execute(
            'INSERT INTO up_sms_attempts (type, customerid, ip, dt) VALUES '
                . implode(', ', array_fill(0, $quantity, '(?, ?, ?, ?)')),
            array_merge(...array_fill(0, $quantity, $args))
        ) !== $quantity || $this->db->Execute(
            'DELETE FROM up_sms_attempts WHERE dt < ?',
            [$now - max($window, $minInterval, 86400)]
        ) === false) {
            return null;
        }

        return [
            'allowed' => true,
            'wait' => 0,
            'ipWait' => 0,
        ];
    }

    private function isCredentialReminderSmsRefused($customerId)
    {
        $smsLimit = $this->checkSmsLimits(USERPANEL_SMS_TYPE_CREDENTIAL_REMINDER, $customerId);
        if ($smsLimit['allowed']) {
            return false;
        }

        if ($smsLimit['ipWait'] > 0) {
            $this->smsWait = $smsLimit['ipWait'];
        } else {
            $this->error = trans('If the provided data is correct, credential reminder has been sent.');
        }

        return true;
    }

    public function getPinResetBaseUrl($divisionUrl): ?string
    {
        $url = trim((string) ($divisionUrl ?: ConfigHelper::getConfig('userpanel.url', '', true)));
        $parts = parse_url($url);
        if (!check_url($url)
            || strcasecmp($parts['scheme'] ?? '', 'https') !== 0
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        return $url;
    }

    private function createPinResetToken($customerId)
    {
        $db = $this->db;
        if ($db->BeginTrans() === false) {
            return null;
        }

        $committed = false;
        try {
            // Serialize issuance and redemption for the same customer.
            if (!$this->lockPinResetCustomer($customerId)
                || $db->Execute(
                    'DELETE FROM up_pin_tokens WHERE customerid = ? AND expires <= ?NOW?',
                    [$customerId]
                ) === false) {
                return null;
            }

            // Do not invalidate an existing link just because another was requested.
            $active = $db->GetOne(
                'SELECT COUNT(*) FROM up_pin_tokens WHERE customerid = ? AND expires > ?NOW?',
                [$customerId]
            );
            if (!is_numeric($active) || (int) $active >= 5) {
                return null;
            }

            $ttl = intval(ConfigHelper::getConfig('userpanel.pin_reset_link_validity', 1800));
            if ($ttl < 1) {
                return null;
            }

            $token = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
            if ($db->Execute(
                'INSERT INTO up_pin_tokens (customerid, token, expires) VALUES (?, ?, ?NOW? + ?)',
                [$customerId, hash('sha256', $token), $ttl]
            ) !== 1 || $db->CommitTrans() === false) {
                return null;
            }
            $committed = true;
            return $token;
        } catch (mysqli_sql_exception $e) {
            return null;
        } finally {
            if (!$committed) {
                $db->RollbackTrans();
            }
        }
    }

    private function lockPinResetCustomer($customerId)
    {
        return $this->db->GetRow(
            'SELECT id, divisionid FROM customers WHERE id = ? AND deleted = 0 FOR UPDATE',
            [$customerId]
        );
    }

    public static function getPinRestrictionDescription()
    {
        return ConfigHelper::getConfig(
            'customers.pin_restriction_description',
            ConfigHelper::getConfig('phpui.pin_restriction_description')
        );
    }

    public static function validateNewPin($pin, $confirmation): ?string
    {
        if (!is_string($pin) || $pin === '' || !is_string($confirmation) || $confirmation === '') {
            return trans('PINs cannot be empty!');
        }
        if ($pin !== $confirmation) {
            return trans('Entered PINs do not match!');
        }

        $minLength = intval(ConfigHelper::getConfig('customers.pin_min_length', ConfigHelper::getConfig('phpui.pin_min_size', 4)));
        $maxLength = intval(ConfigHelper::getConfig('customers.pin_max_length', ConfigHelper::getConfig('phpui.pin_max_size', 6)));
        $characters = ConfigHelper::getConfig(
            'customers.pin_allowed_characters',
            ConfigHelper::getConfig('phpui.pin_allowed_characters', '0123456789')
        );
        if (!validate_random_string($pin, $minLength, $maxLength, $characters)) {
            return trans(
                'PIN should have at least $a, maximum $b characters and contain only \'$c\' characters!',
                $minLength,
                $maxLength,
                $characters
            );
        }

        return null;
    }

    public function resetPin($token, $pinData)
    {
        $result = [
            'customerid' => null,
            'error' => null,
            'done' => false,
            'pin_tip' => null,
        ];

        if (!is_string($token) || !preg_match('/^[0-9a-zA-Z_-]{16}$/', $token)) {
            return $result;
        }

        $customer = $this->db->GetRow(
            'SELECT t.customerid, c.divisionid
            FROM up_pin_tokens t
            JOIN customers c ON c.id = t.customerid
            WHERE t.token = ? AND t.expires > ?NOW? AND c.deleted = 0',
            [hash('sha256', $token)]
        );
        if (empty($customer['customerid'])) {
            return $result;
        }

        $result['customerid'] = $customer['customerid'];
        if (is_array($pinData)) {
            return $this->applyPinReset($customer['customerid'], $token, $pinData, $result);
        }

        ConfigHelper::setFilter($customer['divisionid']);
        try {
            $result['pin_tip'] = self::getPinRestrictionDescription();
            return $result;
        } finally {
            ConfigHelper::setFilter();
        }
    }

    private function applyPinReset($customerId, string $token, array $pinData, array $result): array
    {
        global $LMS;

        $db = $this->db;
        $error = trans('PIN could not be changed. Please try again.');
        if ($db->BeginTrans() === false) {
            $result['error'] = $error;
            return $result;
        }

        $committed = false;
        $divisionPolicy = false;
        try {
            $customer = $this->lockPinResetCustomer($customerId);
            if (!$customer) {
                $result['customerid'] = null;
                return $result;
            }

            // Apply the same division policy as for a signed-in customer.
            $divisionPolicy = true;
            ConfigHelper::setFilter($customer['divisionid']);
            $result['pin_tip'] = self::getPinRestrictionDescription();
            $result['error'] = self::validateNewPin($pinData['pin'] ?? null, $pinData['pin2'] ?? null);
            if ($result['error'] !== null) {
                return $result;
            }

            $claimed = $db->Execute(
                'DELETE FROM up_pin_tokens WHERE customerid = ? AND token = ? AND expires > ?NOW?',
                [$customerId, hash('sha256', $token)]
            );
            if ($claimed === 0) {
                $result['customerid'] = null;
                return $result;
            }

            // The token claim, PIN update and revocation commit together.
            if ($claimed !== 1 || $LMS->UpdateCustomerPIN($customerId, $pinData['pin'], false) === false
                || $db->Execute('DELETE FROM up_pin_tokens WHERE customerid = ?', [$customerId]) === false
                || $db->Execute('DELETE FROM up_sessions WHERE customerid = ?', [$customerId]) === false
                || $db->CommitTrans() === false) {
                $result['error'] = $error;
                return $result;
            }

            $committed = true;
        } catch (mysqli_sql_exception $e) {
            $result['error'] = $error;
            return $result;
        } finally {
            if (!$committed) {
                $db->RollbackTrans();
            }
            if ($divisionPolicy) {
                ConfigHelper::setFilter();
            }
        }

        writesyslog('PIN has been reset with reminder link by customer ID: ' . $customerId, LOG_INFO);

        $result['done'] = true;

        return $result;
    }

    public function getSmsWait()
    {
        return $this->smsWait;
    }

    public function authCodeRequired()
    {
        return $this->authcoderequired != '';
    }

    public function getCustomerPhoneNumbers()
    {
        return $this->phoneNumbers;
    }
}
