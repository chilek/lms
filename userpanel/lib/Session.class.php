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
    private $restrictDataError = null;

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
                    c.pin,
                    c.pinlastchange,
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
                $this->error = trans('Credential reminder couldn\'t be sent!');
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

            if ($remindform['type'] == 1) {
                $subject = ConfigHelper::getConfig('userpanel.reminder_mail_subject');
                $body = ConfigHelper::getConfig('userpanel.reminder_mail_body');
            } else {
                $body = ConfigHelper::getConfig('userpanel.reminder_sms_body');
            }

            //if (preg_match('/^\$[0-9a-z]+\$/', $customer['pin']) || $this->unsecure_pin_validity && time() - $customer['pinlastchange'] > $this->unsecure_pin_validity) {
            $securePin = preg_match('/^\$[0-9a-z]+\$/', $customer['pin']);
            if ($securePin || $this->unsecure_pin_validity) {
                $pin_min_size = intval(ConfigHelper::getConfig(
                    'customers.pin_min_length',
                    ConfigHelper::getConfig(
                        'phpui.pin_min_size',
                        4
                    )
                ));

                //if ($this->unsecure_pin_validity && time() - $customer['pinlastchange'] > $this->unsecure_pin_validity) {
                if ($this->unsecure_pin_validity) {
                    $pin_min_size = intval(ConfigHelper::getConfig('customers.unsecure_pin_min_length', $pin_min_size));
                }

                if (!$pin_min_size) {
                    $pin_min_size = 4;
                }

                $pin_max_size = intval(ConfigHelper::getConfig(
                    'customers.pin_max_length',
                    ConfigHelper::getConfig(
                        'phpui.pin_max_size',
                        6
                    )
                ));

                //if ($this->unsecure_pin_validity && time() - $customer['pinlastchange'] > $this->unsecure_pin_validity) {
                if ($this->unsecure_pin_validity) {
                    $pin_max_size = intval(ConfigHelper::getConfig('customers.unsecure_pin_max_length', $pin_max_size));
                }

                if (!$pin_max_size) {
                    $pin_max_size = 6;
                }

                if ($pin_min_size > $pin_max_size) {
                    $pin_max_size = $pin_min_size;
                }

                $customer['pin'] = generate_random_string(
                    random_int($pin_min_size, $pin_max_size),
                    //$this->unsecure_pin_validity && time() - $customer['pinlastchange'] > $this->unsecure_pin_validity
                    $this->unsecure_pin_validity
                        ? $this->unsecure_pin_allowed_characters
                        : $this->pin_allowed_characters
                );

                $this->db->Execute(
                    'UPDATE customers
                    SET pin = ?, pinlastchange = ?NOW?
                    WHERE id = ?',
                    array(
                        $customer['pin'],
                        $customer['id'],
                    )
                );
            }

            $body = str_replace(
                array(
                    '%id',
                    '%pin',
                    '%extid',
                    '%login',
                ),
                array(
                    $customer['id'],
                    $customer['pin'],
                    $customer['extid'],
                    $customer['id'],
                ),
                $body
            );
            if ($remindform['type'] == 1) {
                $LMS->SendMail(
                    $remindform['email'],
                    array('From' => '<' . ConfigHelper::getConfig('userpanel.reminder_mail_sender') . '>',
                        'To' => '<' . $remindform['email'] . '>',
                        'Subject' => $subject),
                    $body
                );
            } else {
                $sms_options = $LMS->getCustomerSMSOptions();

                $LMS->SendSMS($phone, $body, null, $sms_options ?? null);
            }
            $this->error = trans('Credential reminder has been sent!');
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

                    $this->restore('session_authcode_dt', $session_authcode_dt);

                    $authinfo = $this->GetCustomerAuthInfo($this->id);

                    switch ($this->authcoderequired) {
                        case 'sms':
                            if (time() - $session_authcode_dt < 180) {
                                $this->error = trans('Your one-time password has already been sent via SMS to your phone number within the last 3 minutes.');
                            } else {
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
                if (!$this->isLoginAllowedFromIp()) {
                    $this->error = trans('Logging in to the customer panel is not possible from your network. Please contact customer service.');
                    $this->logLogin('Login denied: not allowed network for login: ' . $this->login);
                } elseif (isset($loginform) && ConfigHelper::getConfig('userpanel.google_recaptcha_sitekey')) {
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

                                    $this->restore('session_authcode_dt', $session_authcode_dt);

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
                                                    if (time() - $session_authcode_dt < 180) {
                                                        $this->error = trans('Your one-time password has already been sent via SMS to your phone number within the last 3 minutes.');
                                                    } else {
                                                        $phones = explode(',', $authinfo['phones']);
                                                        if (count($phones) == 1) {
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
                                                        } else {
                                                            foreach ($phones as &$phone) {
                                                                $phone = Utils::maskPhoneNumber($phone);
                                                            }
                                                            unset($phone);
                                                            $this->phoneNumbers = $phones;
                                                        }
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
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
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
                $this->db->Execute('UPDATE up_sessions SET atime = ? WHERE id = ?', array($now, $this->SID));
                $this->id = $row['customerid'];
                $this->_vdata = $vdata;
                $this->_content = unserialize($row['content']);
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
            die('PHP cURL exension is not installed!');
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

    private static function isNet($net)
    {
        return strpos($net, '/') === false ? check_ip($net) || check_ipv6($net) : check_cidr($net);
    }

    private static function ipInNets($ip, $nets)
    {
        $ipBin = inet_pton($ip);
        foreach ($nets as $net) {
            if (!self::isNet($net)) {
                continue;
            }
            $parts = explode('/', $net, 2);
            $netBin = inet_pton($parts[0]);
            if (strlen($netBin) != strlen($ipBin)) {
                continue;
            }
            $bits = isset($parts[1]) ? intval($parts[1]) : strlen($ipBin) * 8;
            $bytes = intdiv($bits, 8);
            $remain = $bits % 8;
            if (substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }
            if ($remain && ((ord($ipBin[$bytes]) ^ ord($netBin[$bytes])) & (0xFF << (8 - $remain)) & 0xFF)) {
                continue;
            }
            return true;
        }
        return false;
    }

    private static function splitRestrictList($value)
    {
        $nets = [];
        $asns = [];
        foreach (preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $item) {
            if (preg_match('/^AS([0-9]+)$/i', $item, $match)) {
                $asns[] = intval($match[1]);
            } elseif (self::isNet($item)) {
                $nets[] = $item;
            }
        }
        return [$nets, $asns];
    }

    private function asnPrefixes($asns, $dataDir)
    {
        $prefixes = [];
        foreach ($asns as $asn) {
            $file = $dataDir . DIRECTORY_SEPARATOR . 'asn-AS' . intval($asn) . '-prefixes.json';
            $json = is_readable($file) ? json_decode(file_get_contents($file), true) : null;
            if (empty($json['data']['prefixes']) || !is_array($json['data']['prefixes'])) {
                $this->restrictDataError = 'no valid data in ' . $file;
                continue;
            }
            foreach ($json['data']['prefixes'] as $entry) {
                if (!empty($entry['prefix'])) {
                    $prefixes[] = $entry['prefix'];
                }
            }
        }
        return $prefixes;
    }

    private function ipInCountries($ip, $countries, $countryFile)
    {
        $nets = is_readable($countryFile) ? json_decode(file_get_contents($countryFile), true) : null;
        if (!is_array($nets) || ($nets['countries'] ?? null) !== $countries || (empty($nets[4]) && empty($nets[6]))) {
            $this->restrictDataError = 'no valid data in ' . $countryFile;
            return null;
        }
        if (!check_ip($ip)) {
            return self::ipInNets($ip, $nets[6] ?? []);
        }
        $ipLong = ip2long($ip);
        foreach ($nets[4] ?? [] as [$start, $end]) {
            if ($ipLong >= $start && $ipLong <= $end) {
                return true;
            }
        }
        return false;
    }

    private function isLoginAllowedFromIp()
    {
        if (!ConfigHelper::checkConfig('userpanel.restrict_login_check')) {
            return true;
        }
        $ip = Utils::getClientIp();
        if (!check_ip($ip) && !check_ipv6($ip)) {
            return false;
        }

        $countries = [];
        foreach (preg_split('/[\s,]+/', strtoupper(ConfigHelper::getConfig('userpanel.restrict_countries', 'PL')), -1, PREG_SPLIT_NO_EMPTY) as $country) {
            if (preg_match('/^[A-Z]{2}$/', $country)) {
                $countries[$country] = $country;
            }
        }
        $countries = array_values($countries);
        sort($countries);
        $whitelist = ConfigHelper::getConfig('userpanel.restrict_whitelist', '', true);
        $blacklist = ConfigHelper::getConfig('userpanel.restrict_blacklist', '', true);
        $operatorAsns = ConfigHelper::getConfig('userpanel.restrict_asn', '', true);
        $dataDir = (defined('USERPANEL_DIR') ? USERPANEL_DIR : ConfigHelper::getConfig('directories.userpanel_dir', SYS_DIR . DIRECTORY_SEPARATOR . 'userpanel')) . DIRECTORY_SEPARATOR . 'restrict-ebok';
        $countryFile = $dataDir . DIRECTORY_SEPARATOR . 'country-nets.json';
        $operatorFile = $dataDir . DIRECTORY_SEPARATOR . 'operator-asns.json';

        $cacheDir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'restrict-ebok-login';
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . sha1($ip);
        $cacheKey = sha1(implode('|', [
            $ip,
            implode(',', $countries),
            $whitelist,
            $blacklist,
            $operatorAsns,
            @filemtime($countryFile),
            @filemtime($operatorFile),
            implode(',', array_map('filemtime', (array) glob($dataDir . DIRECTORY_SEPARATOR . 'asn-AS*-prefixes.json'))),
        ]));
        if (is_readable($cacheFile)) {
            $cached = json_decode(file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['key'], $cached['time'], $cached['allowed'])
                && $cached['key'] === $cacheKey && time() - $cached['time'] < 3600) {
                return $cached['allowed'];
            }
        }

        $allowed = $this->checkLoginIp($ip, $countries, $whitelist, $blacklist, $operatorAsns, $dataDir, $countryFile, $operatorFile);
        $cacheWritable = (is_dir($cacheDir) || @mkdir($cacheDir, 0755, true)) && is_writable($cacheDir);

        if (isset($this->restrictDataError)) {
            $errorFile = $cacheDir . DIRECTORY_SEPARATOR . 'data-error';
            if (!$cacheWritable || time() - (int) @filemtime($errorFile) >= 3600) {
                writesyslog('Customer login address check: ' . $this->restrictDataError . ', run bin/lms-restrict-ebok.php --fetch', LOG_ERR);
                if ($cacheWritable) {
                    @touch($errorFile);
                }
            }
            return false;
        }

        if ($cacheWritable) {
            @file_put_contents($cacheFile, json_encode([
                'key' => $cacheKey,
                'time' => time(),
                'allowed' => $allowed,
            ]));
        }

        return $allowed;
    }

    private function checkLoginIp($ip, $countries, $whitelist, $blacklist, $operatorAsns, $dataDir, $countryFile, $operatorFile)
    {
        $privateNets = [
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '100.64.0.0/10',
            '127.0.0.0/8',
            '169.254.0.0/16',
            '::1/128',
            'fc00::/7',
            'fe80::/10',
        ];
        if (self::ipInNets($ip, $privateNets)) {
            return true;
        }

        [$denyNets, $denyAsns] = self::splitRestrictList($blacklist);
        if (self::ipInNets($ip, $denyNets) || self::ipInNets($ip, $this->asnPrefixes($denyAsns, $dataDir))) {
            return false;
        }

        [$allowNets] = self::splitRestrictList($whitelist);
        if (self::ipInNets($ip, $allowNets)) {
            return true;
        }

        preg_match_all('/[0-9]+/', $operatorAsns, $matches);
        $asns = Utils::filterIntegers($matches[0]);
        if (empty($asns) && is_readable($operatorFile)) {
            $asns = json_decode(file_get_contents($operatorFile), true);
        }
        if (is_array($asns) && self::ipInNets($ip, $this->asnPrefixes($asns, $dataDir))) {
            return true;
        }

        return $this->ipInCountries($ip, $countries, $countryFile) === true;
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

    public function authCodeRequired()
    {
        return $this->authcoderequired != '';
    }

    public function getCustomerPhoneNumbers()
    {
        return $this->phoneNumbers;
    }
}
