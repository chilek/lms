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
    private ?array $loginStatusDenial = null;
    private ?string $loginFailureReason = null;
    private string $clientIp;
    private $db;
    private $pin_allowed_characters;
    private $unsecure_pin_validity;
    private $unsecure_pin_allowed_characters;
    public $islogged = false;
    public $isPasswdChangeRequired = false;
    public $error;
    public $info;

    private $SID = null;            // session unique ID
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
        $this->clientIp = Utils::getClientIp();
        $this->timeout = $timeout;
        if ($this->clientIp === '') {
            $this->error = trans('Access denied!');
            writesyslog('Access denied: client IP unavailable', LOG_WARNING);
            return;
        }

        if (isset($_GET['override'])) {
            $loginform = $_GET['loginform'];
        } elseif (isset($_POST['loginform'])) {
            $loginform = $_POST['loginform'];
        } elseif (isset($_POST['remindform'])) {
            $remindform = $_POST['remindform'];
        }

        if (isset($loginform) && !is_array($loginform)) {
            $this->error = trans('Access denied!');
            writesyslog('Customer login denied: malformed login form', LOG_WARNING);
            return;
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
            $this->error = trans('If the provided data is correct, credential reminder has been sent.');
            return;
        }

        $sessionCustomerId = null;
        if (isset($_COOKIE['USID']) && $this->_restoreSession()) {
            $sessionCustomerId = $this->id;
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

        if ($this->login && $this->id && !$this->authcoderequired) {
            $this->islogged = true;
            $this->isPasswdChangeRequired = $this->get('passwd_change_required');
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
                                    $this->logSmsLimitDenial($smsLimit);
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

                                $result = $LMS->SendSMS(
                                    $phone,
                                    trans('Your one-time password is: $a', $authcode),
                                    null,
                                    $sms_options ?? null
                                );
                                if (isset($result['status']) && $result['status'] == MSG_ERROR) {
                                    writesyslog('Authentication code SMS could not be sent (customer ID: ' . $this->id . ')', LOG_WARNING);
                                }

                                $this->close();

                                header('Content-Type: application/json');
                                die(json_encode(array(
                                    'info' => trans('Your one-time password has been sent via SMS to your phone number $a.', $maskedPhoneNumber),
                                )));
                            } else {
                                writesyslog('Authentication code request denied: selected SMS number not available (customer ID: ' . $this->id . ')', LOG_WARNING);
                            }
                            break;
                        case 'email':
                            writesyslog('Authentication code request denied: email authentication is not implemented (customer ID: ' . $this->id . ')', LOG_WARNING);
                            break;
                        default:
                            writesyslog('Authentication code request denied: unsupported authentication method (customer ID: ' . $this->id . ')', LOG_WARNING);
                            break;
                    }
                } elseif (empty($loginform['authcode'])) {
                    writesyslog('Authentication code verification denied: missing code (customer ID: ' . $this->id . ')', LOG_WARNING);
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
                    $issuedAt = (int) $this->get('session_authcode_dt');
                    $codeAge = time() - $issuedAt;

                    if ($attempts < 5 && is_string($authcode) && isset($session_authcode)
                        && $codeAge < 300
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
                        $authinfo['lastloginip'] = $this->clientIp;
                        $authinfo['enabled'] = 3;
                        $this->SetCustomerAuthInfo($authinfo);

                        writesyslog('Customer with ID: ' . $this->id . ' (using authentication code) logged in.', LOG_INFO);

                        $this->remove('session_authcode');
                        $this->remove('session_authcode_dt');
                    } else {
                        $this->save('session_authcode_attempts', min($attempts + 1, 5));
                        $this->error = trans('Incorrect one-time password!');

                        $reason = match (true) {
                            $attempts >= 5 => 'attempt limit reached',
                            !is_string($authcode) => 'invalid code format',
                            !isset($session_authcode) || !$issuedAt => 'no active code',
                            $codeAge >= 300 => 'code expired',
                            default => 'incorrect code',
                        };
                        writesyslog('Authentication code verification denied: ' . $reason . ' (customer ID: ' . $this->id . ')', LOG_WARNING);
                    }
                }
            } elseif (isset($loginform['login'])) {
                $this->atime = time();
                $authdata = null;
                if (!is_string($loginform['login']) || (isset($loginform['pwd']) && !is_string($loginform['pwd']))) {
                    $this->loginFailureReason = 'invalid credential format';
                } else {
                    $this->login = trim($loginform['login']);
                    $this->passwd = trim($loginform['pwd'] ?? '');
                    if (!$this->passwd) {
                        $this->loginFailureReason = 'missing password or PIN';
                    } elseif (!ConfigHelper::getConfig('userpanel.google_recaptcha_sitekey')
                        || $this->ValidateRecaptchaResponse($this->loginFailureReason)
                    ) {
                        $authdata = $this->VerifyPassword();
                    }
                }

                if ($authdata != null) {
                    $authinfo = $this->GetCustomerAuthInfo($authdata['id']);
                    if ($authinfo != null && isset($authinfo['enabled'])
                        && $authinfo['enabled'] == 0
                        && time() - $authinfo['failedlogindate'] < 600) {
                        $authdata['passwd'] = null;
                        $this->error = trans('Access is temporarily blocked. Please try again in 10 minutes.');
                        writesyslog('Login denied (temporarily blocked) for customer ID: ' . $authdata['id'], LOG_WARNING);
                    } else {
                        if ($authdata['passwd'] != null) {
                            if ($this->SID !== null && $sessionCustomerId != $authdata['id']) {
                                $this->_destroySession();
                                $this->islogged = false;
                                $this->id = null;
                                $this->error = trans('Access denied!');
                                writesyslog('Login denied due to customer session mismatch (customer ID: ' . $authdata['id'] . ')', LOG_WARNING);
                                return;
                            }

                            $this->islogged = true;
                            $this->isPasswdChangeRequired = $this->unsecure_pin_validity && !preg_match('/^\$[0-9a-z]+\$/', $authdata['passwd']);
                            $this->id = $authdata['id'];
                            $this->authcoderequired = ConfigHelper::getConfig('userpanel.twofactor_auth_type', '', true);

                            if ($this->id) {
                                if ($this->SID === null && !$this->_createSession()) {
                                    $this->islogged = false;
                                    $this->id = null;
                                    $this->authcoderequired = '';
                                    $this->error = trans('Access denied!');
                                    return;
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
                                                writesyslog('Login denied: SMS service not configured (customer ID: ' . $this->id . ')', LOG_WARNING);
                                            } else {
                                                if (empty($authinfo['phones'])) {
                                                    $this->error = trans('You dont\'t have any phone numbers assigned to your account!');
                                                    writesyslog('Login denied: no SMS phone number (customer ID: ' . $this->id . ')', LOG_WARNING);
                                                } else {
                                                    $phones = explode(',', $authinfo['phones']);
                                                    if (count($phones) == 1) {
                                                        $smsLimit = $this->checkSmsLimits(USERPANEL_SMS_TYPE_AUTHCODE, $this->id);
                                                        if (!$smsLimit['allowed']) {
                                                            $this->logSmsLimitDenial($smsLimit);
                                                            $this->smsWait = $smsLimit['wait'];
                                                        } else {
                                                            $authcode = random_int(100000, 999999);
                                                            $this->save('session_authcode_attempts', 0);
                                                            $this->save('session_authcode', $authcode);
                                                            $this->save('session_authcode_dt', time());

                                                            $sms_options = $LMS->getCustomerSMSOptions();

                                                            $phone = reset($phones);
                                                            $result = $LMS->SendSMS(
                                                                $phone,
                                                                trans('Your one-time password is: $a', $authcode),
                                                                null,
                                                                $sms_options ?? null
                                                            );
                                                            if (isset($result['status']) && $result['status'] == MSG_ERROR) {
                                                                writesyslog('Authentication code SMS could not be sent (customer ID: ' . $this->id . ')', LOG_WARNING);
                                                            }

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
                                            writesyslog('Login denied: email authentication is not implemented (customer ID: ' . $this->id . ')', LOG_WARNING);
                                            break;
                                        default:
                                            writesyslog('Login denied: unsupported two-factor authentication method (customer ID: ' . $this->id . ')', LOG_WARNING);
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
                                    $authinfo['lastloginip'] = $this->clientIp;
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
                            $authinfo['failedloginip'] = $this->clientIp;

                            $this->SetCustomerAuthInfo($authinfo);

                            if ($this->loginFailureReason === null) {
                                writesyslog('Bad password for customer ID: ' . $authdata['id'], LOG_WARNING);
                            } else {
                                writesyslog('Login denied: ' . $this->loginFailureReason . ' (customer ID: ' . $authdata['id'] . ')', LOG_WARNING);
                            }
                        } else {
                            writesyslog('Login denied: ' . ($this->loginFailureReason ?? 'credential validation failed') . ' (customer ID: ' . $authdata['id'] . ')', LOG_WARNING);
                        }
                    }
                } else {
                    $this->islogged = false;

                    if ($this->loginStatusDenial !== null) {
                        $customer = $this->loginStatusDenial;
                        $message = 'Customer login denied: customer status not allowed';
                        if (isset($customer['id'])) {
                            $message .= ' (customer ID: ' . (int) $customer['id'];
                            if (isset($customer['status'])) {
                                $message .= ', status: ' . (int) $customer['status'];
                            }
                            $message .= ')';
                        } elseif (isset($customer['status'])) {
                            $message .= ' (status: ' . (int) $customer['status'] . ')';
                        }
                        writesyslog($message, LOG_WARNING);
                    } else {
                        writesyslog(
                            'Customer login denied: ' . ($this->loginFailureReason ?? 'no eligible customer matched'),
                            LOG_WARNING
                        );
                    }

                    if (empty($this->error)) {
                        $this->error = trans('Access denied!');
                    }
                }
            } elseif (empty($loginform['backtologinform'])) {
                if (array_key_exists('authcode', $loginform) || array_key_exists('phone-number', $loginform)) {
                    writesyslog('Authentication code request denied: no pending login session', LOG_WARNING);
                } else {
                    writesyslog('Customer login denied: missing login', LOG_WARNING);
                }
            }
        }

        $this->save('session_authcoderequired', $this->authcoderequired);
    }

    private function logSmsLimitDenial(array $limit): void
    {
        $reason = empty($limit['unavailable']) ? 'SMS rate limit reached' : 'SMS quota check unavailable';
        writesyslog('Authentication code request denied: ' . $reason . ' (customer ID: ' . $this->id . ')', LOG_WARNING);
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

    private function _setUSIDCookie($value): bool
    {
        // Flags match lib/Session::_setSIDCookie(). An empty value still
        // deletes the cookie (PHP sends Expires in the past and Max-Age=0).
        $written = setcookie('USID', $value, array(
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
        ));
        if (!$written && $value !== '') {
            writesyslog('Unable to set login session cookie (customer ID: ' . $this->id . ')', LOG_WARNING);
        }
        return $written;
    }

    private function _createSession(): bool
    {
        $this->SID = $this->makeSID();
        $this->_content = array();
        $this->atime = $now = time();
        $result = $this->db->Execute(
            'INSERT INTO up_sessions (id, customerid, ctime, mtime, atime, vdata, content) VALUES (?, ?, ?, ?, ?, ?, ?)',
            array(
                $this->SID,
                $this->id,
                $now,
                $now,
                $now,
                serialize(Utils::getSessionVData($this->clientIp)),
                serialize($this->_content),
            )
        );
        if ($result === false) {
            $this->SID = null;
            writesyslog('Unable to create login session in database (customer ID: ' . $this->id . ')', LOG_WARNING);
            return false;
        }
        if (!$this->_setUSIDCookie($this->SID)) {
            $this->db->Execute('DELETE FROM up_sessions WHERE id = ?', [$this->SID]);
            $this->SID = null;
            return false;
        }
        return true;
    }

    private function _restoreSession(): bool
    {
        $this->SID = $_COOKIE['USID'];
        $row = $this->db->GetRow('SELECT * FROM up_sessions WHERE id = ?', array($this->SID));

        if (!$row) {
            $this->SID = null;
            $this->_setUSIDCookie('');
            writesyslog('Session expired or not found', LOG_INFO);
            return false;
        }

        $now = time();
        $customerId = empty($row['customerid']) ? null : intval($row['customerid']);
        $vdata = Utils::getSessionVData($this->clientIp);
        if ($row['mtime'] < $now - $this->timeout && $row['atime'] < $now - $this->timeout) {
            writesyslog('Session expired' . ($customerId !== null ? ' (customer ID: ' . $customerId . ')' : ''), LOG_INFO);
        } elseif (serialize($vdata) !== $row['vdata']) {
            writesyslog('Session IP address or browser changed' . ($customerId !== null ? ' (customer ID: ' . $customerId . ')' : ''), LOG_WARNING);
        } else {
            $this->db->Execute('UPDATE up_sessions SET atime = ? WHERE id = ?', [$now, $this->SID]);
            $this->id = $row['customerid'];
            $this->_content = unserialize($row['content']);
            $this->atime = $now;
            return true;
        }

        $this->_destroySession();
        return false;
    }

    private function _saveSession()
    {
        if ($this->SID && ($this->autoupdate || $this->_updated)) {
            $result = $this->db->Execute(
                'UPDATE up_sessions SET content = ?, mtime = ?NOW? WHERE id = ?',
                array(
                    serialize($this->_content),
                    $this->SID,
                )
            );
            if ($result === false) {
                writesyslog('Unable to save login session in database (customer ID: ' . $this->id . ')', LOG_WARNING);
            }
        }
    }

    private function _destroySession()
    {
        if ($this->SID !== null) {
            $this->db->Execute('DELETE FROM up_sessions WHERE id = ?', [$this->SID]);
        }
        $this->_content = array();
        $this->SID = null;
        $this->_setUSIDCookie('');
    }

    private function ValidateRecaptchaResponse(?string &$reason = null): bool
    {
        $response = $_POST['g-recaptcha-response'] ?? null;
        if (!is_string($response) || $response === '') {
            $reason = 'missing or malformed reCAPTCHA response';
            return false;
        }

        $secret = ConfigHelper::getConfig('userpanel.google_recaptcha_secret');
        if (empty($secret)) {
            $reason = 'reCAPTCHA secret not configured';
            return false;
        }
        if (!function_exists('curl_init')) {
            $reason = 'reCAPTCHA unavailable: PHP cURL missing';
            return false;
        }

        $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
        if ($ch === false) {
            $reason = 'reCAPTCHA verification unavailable';
            return false;
        }

        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'secret' => $secret,
                'response' => $response,
                'remoteip' => $this->clientIp,
            ]),
        ));

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $result = is_string($res) && $httpCode === 200 ? json_decode($res, true) : null;
        if (!is_array($result) || !isset($result['success'])) {
            $reason = 'reCAPTCHA verification unavailable';
            return false;
        }
        if ($result['success'] !== true) {
            $reason = 'reCAPTCHA verification rejected';
            return false;
        }

        return true;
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
            writesyslog('Session idle time limit exceeded (customer ID: ' . $this->id . ')', LOG_INFO);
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

        if (strlen($string)) {
            $this->loginFailureReason = 'PIN format rejected by configured policy';
            return false;
        }
        return true;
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
        if ($passwd === null || $passwd === '') {
            $this->loginFailureReason = 'no PIN or password configured for account';
            return false;
        }

        if ($this->unsecure_pin_validity && !preg_match('/^\$[0-9a-z]+\$|^[0-9a-f]{32}$/iD', $passwd)
            && time() - $passwdlastchange >= $this->unsecure_pin_validity) {
            $this->loginFailureReason = 'PIN expired';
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

    private function findLoginCustomer(string $query, array $params, bool $limit = false): ?int
    {
        $allowedStatuses = $this->getAllowedCustomerStatus();
        if (!isset($allowedStatuses)) {
            $customerId = $this->db->GetOne('SELECT c.id ' . $query . ($limit ? ' LIMIT 1' : ''), $params);
            return empty($customerId) ? null : (int) $customerId;
        }

        $customers = $this->db->GetAll('SELECT DISTINCT c.id, c.status ' . $query, $params);
        if (empty($customers)) {
            return null;
        }

        foreach ($customers as $customer) {
            if (isset($customer['status']) && in_array((int) $customer['status'], $allowedStatuses, true)) {
                return (int) $customer['id'];
            }
        }

        $this->loginStatusDenial = count($customers) === 1 ? reset($customers) : [];

        return null;
    }

    private function GetCustomerIDByPhoneAndPIN()
    {
        $authinfo['id'] = $this->findLoginCustomer(
            'FROM customers c, customercontacts cc
            WHERE customerid = c.id
                AND contact = ? AND cc.type < ?
                AND deleted = 0',
            array(
                $this->login,
                CONTACT_EMAIL,
            ),
            true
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
            $this->loginFailureReason = 'invalid customer ID format';
            return null;
        }

        $authinfo['id'] = $this->findLoginCustomer(
            'FROM customers c
            WHERE id = ?
                AND deleted = 0',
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
        $authinfo['id'] = $this->findLoginCustomer(
            'FROM customers c
            JOIN documents d ON d.customerid = c.id
            WHERE fullnumber = ?
                AND deleted = 0',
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
        $authinfo['id'] = $this->findLoginCustomer(
            'FROM customers c, customercontacts cc
            WHERE cc.customerid = c.id
                AND contact = ?
                    AND cc.type & ? > 0
                    AND deleted = 0',
            array(
                $this->login,
                CONTACT_EMAIL | CONTACT_INVOICES | CONTACT_NOTIFICATIONS,
            ),
            true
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
            $this->loginFailureReason = 'invalid node credentials format';
            return null;
        }

        $authinfo['id'] = $this->findLoginCustomer(
            'FROM nodes n
            JOIN customers c ON c.id = n.ownerid
            WHERE n.name = ?',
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
            $this->loginFailureReason = 'invalid tax or personal identifier format';
            return null;
        }

        $authinfo['id'] = $this->findLoginCustomer(
            "FROM customers c
            WHERE deleted = 0
                AND (REPLACE(REPLACE(ssn, '-', ''), ' ', '') = ? OR REPLACE(REPLACE(ten, '-', ''), ' ', '') = ?)",
            array($ssnten, $ssnten),
            true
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
        $customer_extid_service_provider_id = intval(ConfigHelper::getConfig('userpanel.authentication_customer_extid_service_provider_id', ''));
        $authinfo['id'] = $this->findLoginCustomer(
            'FROM customers c
            JOIN customerextids e ON e.customerid = c.id
            WHERE c.deleted = 0
                AND e.extid = ?
                AND e.serviceproviderid ' . (empty($customer_extid_service_provider_id) ? ' IS NULL' : ' = ' . $customer_extid_service_provider_id),
            array(
                $this->login,
            ),
            true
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
        $this->loginStatusDenial = null;
        $this->loginFailureReason = null;
        if (empty($this->login)) {
            $this->loginFailureReason = 'missing login';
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
            default:
                $this->loginFailureReason = 'unsupported login method';
                return null;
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
        $unavailable = ['allowed' => false, 'wait' => 60, 'ipWait' => 0, 'unavailable' => true];
        $db = $this->db;
        if ($this->clientIp === '' || $quantity < 1 || $db->BeginTrans() === false) {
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

        $ip = $this->clientIp;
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
                    . ', IP: ' . $this->clientIp . ', wait: ' . $wait . ' s)',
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
