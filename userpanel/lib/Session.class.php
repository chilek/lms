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

use PragmaRX\Google2FA\Google2FA;

class Session
{
    private const PIN_RESET_PERIOD = 60;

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
            $sms_service = $LMS->getCustomerSMSService();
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
                if (!$this->isCredentialReminderRefused(null, $remindform['type'] == 1)) {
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
                writesyslog('Credential reminder has not been sent: configure a valid userpanel URL that matches the PIN recovery HTTPS setting', LOG_ERR);
                $this->error = trans('If the provided data is correct, credential reminder has been sent.');
                return;
            }

            if ($this->isCredentialReminderRefused($customer['id'], $remindform['type'] == 1)) {
                return;
            }

            if ($remindform['type'] == 1) {
                $subject = ConfigHelper::getConfig('userpanel.reminder_mail_subject');
                $body = ConfigHelper::getConfig('userpanel.reminder_mail_body', "ID: %id\n%link");
            } else {
                $body = ConfigHelper::getConfig('userpanel.reminder_sms_body', 'ID: %id %link');
            }

            $body = $this->pinRecoveryMessage(
                $customer,
                $pinResetUrl,
                $body,
                $remindform['type'] == 1 ? "\n" : ' ',
                time()
            );
            if ($body === null) {
                $this->error = trans('If the provided data is correct, credential reminder has been sent.');
                return;
            }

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

        if (!empty($loginform['backtologinform'])
            || ($this->get('session_auth_contact_started')
                && time() - (int) $this->get('session_auth_contact_started') >= 300)) {
            if (empty($loginform['backtologinform'])) {
                $this->error = trans('This login step has expired. Log in again.');
            }
            $this->authcoderequired = '';
            $this->login = null;
            $this->id = null;
            $this->clearLoginCode();
            $this->remove('session_login');
            $this->remove('session_authcoderequired');
            $this->remove('session_id');
            unset($loginform);
        }

        if ($this->login && $this->id && !$this->authcoderequired) {
            $this->islogged = true;
            $this->isPasswdChangeRequired = $this->get('passwd_change_required');
        } elseif (is_array($loginform ?? null)) {
            if ($this->authcoderequired && $this->id) {
                $appLogin = $this->get('session_auth_app');
                $fallback = !empty($loginform['use_email']) ? 'email' : (!empty($loginform['use_sms']) ? 'sms' : null);
                if ($appLogin && !$this->validatePostToken()) {
                    if ($fallback !== null) {
                        $this->error = trans('This login step has expired. Log in again.');
                    }
                    return;
                }
                if ($appLogin && $fallback !== null) {
                    if ($fallback === 'email' ? $this->canSendLoginAppEmail() : $this->canSendLoginAppSms()) {
                        $this->save('session_auth_contact', $fallback);
                    } else {
                        $this->error = $fallback === 'email'
                            ? trans('No email address is available for sending a login code.')
                            : trans('No mobile number is available for sending a login code.');
                    }
                } elseif ($contactPrompt = $this->get('session_auth_contact')) {
                    if ($this->validatePostToken() && array_key_exists('contact', $loginform)) {
                        $this->deliverLoginCode($loginform['contact'], true, $appLogin ? $contactPrompt : null);
                    }
                } elseif (!empty($loginform['authcode'])) {
                    writesyslog('Login attempt (using authentication code) by customer ID: ' . $this->id, LOG_INFO);

                    $authinfo = $this->GetCustomerAuthInfo($this->id);
                    $authcode = $loginform['authcode'];
                    $attempts = (int) $this->get('session_authcode_attempts');
                    $issuedAt = (int) $this->get('session_authcode_dt');
                    $codeAge = time() - $issuedAt;

                    if ($authinfo !== null && $authinfo !== false && $attempts < 5 && is_string($authcode)
                        && ($appLogin
                            ? $this->verifyLoginAppCode($authcode, $appLogin)
                            : isset($session_authcode) && time() - (int) $this->get('session_authcode_dt') < 300
                                && hash_equals((string) $session_authcode, $authcode))) {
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

                        $this->clearLoginCode();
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
                        && time() - $authinfo['failedlogindate'] < self::loginTimeout(
                            'login_lockout_duration_minutes',
                            USERPANEL_LOGIN_LOCKOUT_DURATION_MINUTES
                        )) {
                        $authdata['passwd'] = null;
                        $this->error = trans('Access denied!');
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

                                    $this->clearLoginCode();
                                    $this->save('session_auth_contact_started', time());
                                    $customer = self::pinRecoveryTransportAllowed() ? $this->getPinResetCustomer($this->id) : null;
                                    if (!empty($customer['app_enabled'])) {
                                        $this->save('session_auth_app', $this->loginAppState($customer));
                                    } else {
                                        $this->deliverLoginCode();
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

                            if (time() - $authinfo['failedlogindate'] < self::loginTimeout(
                                'login_failure_window_minutes',
                                USERPANEL_LOGIN_FAILURE_WINDOW_MINUTES
                            )) {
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

    private static function loginTimeout(string $key, int $default): int
    {
        $minutes = filter_var(ConfigHelper::getConfig('userpanel.' . $key, $default), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => USERPANEL_LOGIN_MAX_TIMEOUT_MINUTES],
        ]);

        return ($minutes === false ? $default : $minutes) * 60;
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
                AND contact = ? AND (cc.type & ?) > 0 AND (cc.type & ?) = 0
                AND deleted = 0',
            array(
                $this->login,
                CONTACT_MOBILE | CONTACT_LANDLINE | CONTACT_FAX,
                CONTACT_DISABLED,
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
                up_customers.id AS lastlogininfo
            FROM customers c
            LEFT JOIN up_customers ON up_customers.customerid = c.id
            WHERE c.id = ?',
            [$customerid]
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

    private function getDeliveryLimitWait($where, array $params, $limit, $window, $now)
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
        return $this->checkDeliveryLimits($type, $customerId, $quantity);
    }

    private function checkDeliveryLimits($type, $customerId, int $quantity = 1, bool $email = false): array
    {
        $unavailable = ['allowed' => false, 'wait' => 60, 'ipWait' => 0, 'unavailable' => true];
        $db = $this->db;
        if ($this->clientIp === '' || $type < 0 || ($email && !$type) || $quantity < 1 || $db->BeginTrans() === false) {
            return $unavailable;
        }

        $locked = false;
        $committed = false;
        try {
            // Reserve quota before handing a message to the delivery provider.
            $lock = $db->LockByHandle(LOCK_USERPANEL_SMS);
            $locked = $db->GetDbType() === LMSDB::POSTGRESQL ? $lock !== false : (int) $lock === 1;
            if (!$locked) {
                return $unavailable;
            }

            $errorCount = count($db->GetErrors());
            $result = $this->reserveDeliveryQuota($type, $customerId, $quantity, $email);
            if ($result === null || LMSDB::hasQueryErrors($db, $errorCount) || $db->CommitTrans() === false) {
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

    private function reserveDeliveryQuota($type, $customerId, int $quantity, bool $email)
    {
        $now = time();
        $channel = $email ? 'e-mail' : 'SMS';
        $prefix = $email ? 'userpanel.email_' : 'userpanel.sms_';
        $window = intval(ConfigHelper::getConfig($prefix . 'limit_window', 3600));
        $customerLimit = intval(ConfigHelper::getConfig($prefix . 'limit_per_customer', 5));
        $ipLimit = intval(ConfigHelper::getConfig($prefix . 'limit_per_ip', 10));
        $dailyLimit = intval(ConfigHelper::getConfig($prefix . 'daily_limit', 0));
        $minInterval = intval(ConfigHelper::getConfig($prefix . 'min_interval', 60));

        // Keep existing SMS attempts intact; negative types separate e-mail attempts in the same table.
        $channelFilter = $email ? 'type < 0' : 'type >= 0';
        $storedType = $email ? -$type : $type;

        $ip = $this->clientIp;
        if (strpos($ip, ':') !== false && ($binaryIp = inet_pton($ip)) !== false) {
            $ip = inet_ntop(substr($binaryIp, 0, 8) . str_repeat("\0", 8)) . '/64';
        }

        $ipWait = $customerWait = $intervalWait = $dailyWait = 0;

        if ($window > 0 && $ipLimit > 0) {
            $ipWait = ($quantity > $ipLimit
                ? $window
                : $this->getDeliveryLimitWait($channelFilter . ' AND ip = ?', [$ip], $ipLimit - $quantity + 1, $window, $now));
        }

        if (!empty($customerId)) {
            $customerId = intval($customerId);
            if ($window > 0 && $customerLimit > 0) {
                $customerWait = ($quantity > $customerLimit
                    ? $window
                    : $this->getDeliveryLimitWait($channelFilter . ' AND customerid = ?', [$customerId], $customerLimit - $quantity + 1, $window, $now));
            }
            if ($minInterval > 0) {
                $intervalWait = $this->getDeliveryLimitWait('customerid = ? AND type = ?', [$customerId, $storedType], 1, $minInterval, $now);
            }
            if ($dailyLimit > 0) {
                $dailyWait = ($quantity > $dailyLimit
                    ? 86400
                    : $this->getDeliveryLimitWait($channelFilter . ' AND customerid IS NOT NULL', [], $dailyLimit - $quantity + 1, 86400, $now));
            }
        }

        $wait = max($ipWait, $customerWait, $intervalWait, $dailyWait);

        if ($wait > 0) {
            if ($dailyWait > 0) {
                writesyslog('Userpanel daily ' . $channel . ' limit (' . $dailyLimit . ') exceeded', LOG_WARNING);
            }
            writesyslog(
                'Userpanel ' . $channel . ' sending refused (type: ' . $type . ', customer ID: ' . (empty($customerId) ? '-' : $customerId)
                    . ', IP: ' . $this->clientIp . ', wait: ' . $wait . ' s)',
                LOG_WARNING
            );

            return [
                'allowed' => false,
                'wait' => $wait,
                'ipWait' => $ipWait,
            ];
        }

        $args = [$storedType, $customerId ?: null, $ip, $now];
        if ($this->db->Execute(
            'INSERT INTO up_sms_attempts (type, customerid, ip, dt) VALUES '
                . implode(', ', array_fill(0, $quantity, '(?, ?, ?, ?)')),
            array_merge(...array_fill(0, $quantity, $args))
        ) !== $quantity || $this->db->Execute(
            'DELETE FROM up_sms_attempts WHERE ' . $channelFilter . ' AND dt < ?',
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

    private function isCredentialReminderRefused($customerId, bool $email): bool
    {
        $limit = $this->checkDeliveryLimits(USERPANEL_SMS_TYPE_CREDENTIAL_REMINDER, $customerId, email: $email);
        if ($limit['allowed']) {
            return false;
        }

        if (!$email && $limit['ipWait'] > 0) {
            $this->smsWait = $limit['ipWait'];
        } else {
            $this->error = trans('If the provided data is correct, credential reminder has been sent.');
        }

        return true;
    }

    public function getPinResetBaseUrl($divisionUrl): ?string
    {
        $url = trim((string) ($divisionUrl ?: ConfigHelper::getConfig('userpanel.url', '', true)));
        $parts = parse_url($url);
        $schemes = self::pinRecoveryRequiresHttps() ? ['https'] : ['https', 'http'];
        if (!check_url($url)
            || !in_array(strtolower($parts['scheme'] ?? ''), $schemes, true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        return $url;
    }

    private const PIN_APP_PERIOD = 30;
    private const PIN_APP_RECOVERY_STEPS = 4;
    private const PIN_ATTEMPT_APP = 0;
    private const PIN_ATTEMPT_ENROLLMENT = 1;
    private const PIN_ATTEMPT_LINK = 2;
    private const PIN_ATTEMPT_LOGIN = 3;
    private const PIN_ATTEMPT_DISABLE = 4;

    private static function pinRecoveryRequiresHttps(): bool
    {
        return (string) ConfigHelper::getConfig('userpanel.pin_recovery_require_https', '1') !== '0';
    }

    public static function pinRecoveryTransportAllowed(): bool
    {
        return UserpanelPinRecoveryKeys::isHttps() || !self::pinRecoveryRequiresHttps();
    }

    public static function pinAppEnabled(): bool
    {
        global $DB;

        return self::pinRecoveryTransportAllowed() && UserpanelPinRecoveryKeys::any($DB);
    }

    public function hasPinAppKey(): bool
    {
        return $this->getPinAppStatus() !== null;
    }

    public function getPinAppStatus(): ?bool
    {
        if (!$this->islogged || !self::pinRecoveryTransportAllowed()) {
            return null;
        }
        $customer = $this->getPinResetCustomer($this->id);
        return empty($customer['app_key']) ? null : $customer['app_enabled'];
    }

    private function pinAppSecret(int $customerId, string $nonce, #[\SensitiveParameter] string $key): string
    {
        // The database stores only the random enrollment nonce, never the TOTP secret.
        return (new Google2FA())->toBase32(substr(hash_hmac(
            'sha256',
            "lms-userpanel-pin-app-v1\0" . $customerId . "\0" . $nonce,
            $key,
            true
        ), 0, 20));
    }

    private function pinAppCode(#[\SensitiveParameter] array $customer, int $step): ?string
    {
        if (empty($customer['app_key'])) {
            return null;
        }
        $secret = $this->pinAppSecret((int) $customer['id'], $customer['app_nonce'], $customer['app_key']['key']);
        return (new Google2FA())->oathTotp($secret, $step);
    }

    private static function pinAppLastUsedStep(array $customer): int
    {
        return max((int) $customer['app_last_used_step'], intdiv((int) $customer['pinlastchange'], self::PIN_APP_PERIOD));
    }

    private function pinAppMatches(#[\SensitiveParameter] array $customer, string $code, int $step, int $validSteps = 2): bool
    {
        return $this->findPinAppStep($customer, $code, $step, $validSteps) !== null;
    }

    private function findPinAppStep(#[\SensitiveParameter] array $customer, string $code, int $step, int $validSteps): ?int
    {
        if (!preg_match('/^[0-9]{6}$/D', $code)) {
            return null;
        }
        // Never reaccept a code already consumed by enrollment, login or recovery.
        for ($candidate = $step; $candidate > $step - $validSteps; $candidate--) {
            if ($candidate > self::pinAppLastUsedStep($customer)
                && ($expected = $this->pinAppCode($customer, $candidate)) !== null
                && hash_equals($expected, $code)) {
                return $candidate;
            }
        }
        return null;
    }

    private function loginAppState(#[\SensitiveParameter] array $customer): string
    {
        return hash_hmac('sha256', $this->pinAppEnrollmentState($customer), $customer['app_nonce']);
    }

    private function verifyLoginAppCode(#[\SensitiveParameter] string $code, string $state): bool
    {
        if (!self::pinRecoveryTransportAllowed() || !$this->reservePinAttempt((int) $this->id, self::PIN_ATTEMPT_LOGIN)
            || $this->db->BeginTrans() === false) {
            return false;
        }

        $committed = false;
        try {
            $customer = $this->getPinResetCustomer($this->id, true);
            if (empty($customer['app_enabled']) || !hash_equals($this->loginAppState($customer), $state)) {
                return false;
            }
            $step = $this->findPinAppStep($customer, $code, intdiv(time(), self::PIN_APP_PERIOD), 2);
            if ($step === null || $this->db->Execute(
                'UPDATE up_pin_apps SET last_used_step = ? WHERE customerid = ?',
                [$step, $this->id]
            ) !== 1) {
                return false;
            }
            $committed = $this->db->CommitTrans() !== false;
            return $committed;
        } catch (mysqli_sql_exception $e) {
            return false;
        } finally {
            if (!$committed) {
                $this->db->RollbackTrans();
            }
        }
    }

    private function quotaClientIp(): string
    {
        return $this->clientIp ?? $this->ip ?? '';
    }

    private static function quotaIp(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || ($packed = inet_pton($ip)) === false) {
            return null;
        }
        if (strlen($packed) === 4) {
            return $ip;
        }
        if (substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            return inet_ntop(substr($packed, 12));
        }
        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    private function reservePinAttempt(int $customerId, int $purpose, ?bool &$limited = null): bool
    {
        $limited = false;
        $ip = self::quotaIp($this->quotaClientIp());
        $db = $this->db;
        if ($ip === null || $db->BeginTrans() === false) {
            return false;
        }
        $locked = $committed = false;
        try {
            $lock = $db->LockByHandle(LOCK_USERPANEL_PIN_APP);
            $locked = $db->GetDbType() === LMSDB::POSTGRESQL ? $lock !== false : (int) $lock === 1;
            if (!$locked) {
                return false;
            }
            $now = time();
            $cutoff = $now - 600;
            $errors = count($db->GetErrors());
            if ($db->Execute('DELETE FROM up_pin_app_attempts WHERE dt <= ?', [$cutoff]) === false) {
                return false;
            }
            $customerAttempts = $db->GetOne(
                'SELECT COUNT(*) FROM up_pin_app_attempts WHERE customerid = ? AND purpose = ?',
                [$customerId, $purpose]
            );
            $ipAttempts = $db->GetOne(
                'SELECT COUNT(*) FROM up_pin_app_attempts WHERE ip = ? AND purpose = ?',
                [$ip, $purpose]
            );
            if (LMSDB::hasQueryErrors($db, $errors)) {
                return false;
            }
            $limited = (int) $customerAttempts >= 5 || (int) $ipAttempts >= 20;
            if ($limited
                || $db->Execute('INSERT INTO up_pin_app_attempts (customerid, ip, dt, purpose) VALUES (?, ?, ?, ?)', [$customerId, $ip, $now, $purpose]) === false
                || $db->CommitTrans() === false) {
                return false;
            }
            $committed = true;
            return true;
        } catch (mysqli_sql_exception $e) {
            return false;
        } finally {
            if (!$committed) {
                $db->RollbackTrans();
            }
            if ($locked) {
                $db->UnLockByHandle(LOCK_USERPANEL_PIN_APP);
            }
        }
    }

    private function clearLoginCode(): void
    {
        foreach (['session_authcode', 'session_authcode_dt', 'session_authcode_attempts',
            'session_auth_contact', 'session_auth_contact_started', 'session_auth_app'] as $key) {
            $this->remove($key);
        }
    }

    private function normalizeCodeContact(string $contact, bool $email): string
    {
        $contact = trim($contact);
        if ($email) {
            return check_email($contact) ? strtolower($contact) : '';
        }
        if (!preg_match('/^\+?[0-9][0-9 ()-]*$/D', $contact)) {
            return '';
        }
        return preg_replace('/[^0-9]/', '', $contact);
    }

    private function codeEmailSender(): string
    {
        return (string) ConfigHelper::getConfig(
            'userpanel.reminder_mail_sender',
            ConfigHelper::getConfig('userpanel.smtp_username', ConfigHelper::getConfig('mail.smtp_username', ''))
        );
    }

    private function loginEmailAvailable(string $sender): bool
    {
        return $this->authcoderequired === 'email' && $this->codeEmailAvailable($sender);
    }

    private function codeEmailAvailable(string $sender): bool
    {
        return check_email($sender) && !ConfigHelper::getConfig('mail.debug_email');
    }

    private function codeDeliveryContacts(bool $emailAvailable, bool $smsAvailable): array
    {
        $mask = ($emailAvailable ? CONTACT_EMAIL : 0)
            | ($smsAvailable ? CONTACT_MOBILE | CONTACT_LANDLINE : 0);
        $contacts = [];
        if ($mask) {
            $rows = $this->db->GetAll(
                'SELECT cc.contact, cc.type FROM customercontacts cc
                JOIN customers c ON c.id = cc.customerid
                WHERE cc.customerid = ? AND c.deleted = 0 AND (cc.type & ?) > 0 AND (cc.type & ?) = 0
                    AND ((cc.type & ?) > 0 OR NOT EXISTS (
                        SELECT 1 FROM customercontacts flagged
                        WHERE flagged.customerid = cc.customerid AND (flagged.type & ?) > 0
                    ))
                ORDER BY cc.id',
                [$this->id, $mask, CONTACT_DISABLED, CONTACT_USERPANEL_LOGIN, CONTACT_USERPANEL_LOGIN]
            );
            foreach ($rows ?: [] as $row) {
                $email = (bool) ($row['type'] & CONTACT_EMAIL);
                if ($email ? !$emailAvailable
                    : (!$smsAvailable || !($row['type'] & (CONTACT_MOBILE | CONTACT_USERPANEL_LOGIN)))) {
                    continue;
                }
                $value = $this->normalizeCodeContact($row['contact'], $email);
                if ($value !== '') {
                    $key = ($email ? 'email:' : 'sms:') . $value;
                    $contacts[$key] ??= [
                        'address' => trim($row['contact']),
                        'email' => $email,
                    ];
                }
            }
        }

        return $contacts;
    }

    private function findCodeDeliveryContact(array $contacts, $requested): ?array
    {
        $email = is_string($requested) && str_contains($requested, '@');
        $value = is_string($requested) && strlen($requested) <= 255
            ? $this->normalizeCodeContact($requested, $email) : '';
        return $contacts[($email ? 'email:' : 'sms:') . $value] ?? null;
    }

    public function canSendLoginAppEmail(): bool
    {
        return $this->loginEmailAvailable($this->codeEmailSender()) && (bool) $this->codeDeliveryContacts(true, false);
    }

    public function canSendLoginAppSms(): bool
    {
        global $LMS;

        return $LMS->getCustomerSMSService() && (bool) $this->codeDeliveryContacts(false, true);
    }

    private function deliverLoginCode($requested = null, bool $manual = false, ?string $appFallback = null): void
    {
        global $LMS;

        $sender = $this->codeEmailSender();
        $emailAvailable = $appFallback !== 'sms' && $this->loginEmailAvailable($sender);
        $smsAvailable = $appFallback !== 'email' && (bool) $LMS->getCustomerSMSService();
        $contacts = $this->codeDeliveryContacts($emailAvailable, $smsAvailable);
        if (!$contacts) {
            $smsNotConfigured = $appFallback !== 'email' && !$smsAvailable && $this->codeDeliveryContacts(false, true);
            writesyslog(($smsNotConfigured
                ? 'Login denied: SMS service not configured'
                : 'Login denied: no contact available for sending a login code') . ' (customer ID: ' . $this->id . ')', LOG_WARNING);
            if ($appFallback !== null) {
                $this->remove('session_auth_contact');
            } else {
                $this->_destroySession();
                $this->authcoderequired = '';
                $this->login = null;
                $this->id = null;
            }
            $this->error = $smsNotConfigured
                ? trans('SMS sending service is not configured!')
                : trans('No contact is available for sending a login code. Contact support.');
            return;
        }

        $channels = array_column($contacts, 'email');
        $emailListed = in_array(true, $channels, true);
        $smsListed = in_array(false, $channels, true);
        $this->save('session_auth_contact', $emailListed ? ($smsListed ? 'both' : 'email') : 'sms');

        if (!$manual) {
            return;
        }
        $attempts = (int) $this->get('session_authcode_attempts');
        if ($attempts >= 5) {
            $this->error = trans('This login step has expired. Log in again.');
            return;
        }
        $contact = $this->findCodeDeliveryContact($contacts, $requested);
        if ($contact === null) {
            writesyslog('Authentication code request denied: selected contact not available (customer ID: ' . $this->id . ')', LOG_WARNING);
            $this->save('session_authcode_attempts', $attempts + 1);
            $this->error = trans('Enter an active contact saved on your account.');
            return;
        }

        if ($this->sendLoginCode($contact['address'], $contact['email'], $sender)) {
            $this->remove('session_auth_contact');
            $this->remove('session_auth_contact_started');
            $this->remove('session_auth_app');
        } elseif ($contact['email'] && $smsListed) {
            $this->authcoderequired = 'sms';
            $this->save('session_auth_contact', 'sms');
        }
    }

    public static function formatOneTimeCode(#[\SensitiveParameter] string $code): string
    {
        return trans('Your one-time code: $a', $code);
    }

    private function sendLoginCode(string $recipient, bool $email, string $sender): bool
    {
        global $LMS;

        $limit = $this->checkDeliveryLimits(USERPANEL_SMS_TYPE_AUTHCODE, $this->id, email: $email);
        if (!$limit['allowed']) {
            if ($email) {
                $reason = empty($limit['unavailable']) ? 'e-mail rate limit reached' : 'e-mail quota check unavailable';
                writesyslog('Authentication code request denied: ' . $reason . ' (customer ID: ' . $this->id . ')', LOG_WARNING);
            } else {
                $this->logSmsLimitDenial($limit);
            }
            if (!$email) {
                $this->smsWait = $limit['wait'];
            }
            $this->error = trans('The login code could not be sent. Try again.');
            return false;
        }

        $code = random_int(100000, 999999);
        $message = self::formatOneTimeCode($code);
        try {
            if ($email) {
                $sent = $LMS->SendMail($recipient, [
                    'From' => '<' . $sender . '>',
                    'To' => '<' . $recipient . '>',
                    'Subject' => trans('eBOK login code'),
                ], $message, smtp_options: ['debug_level' => 0]) === MSG_SENT;
            } else {
                $options = $LMS->getCustomerSMSOptions() ?? [];
                $options['debug_phone'] = '';
                $result = $LMS->SendSMS($recipient, $message, null, $options);
                $sent = in_array($result['status'] ?? null, [MSG_NEW, MSG_SENT, MSG_DELIVERED], true);
            }
        } catch (Throwable $e) {
            $sent = false;
        }
        if (!$sent) {
            writesyslog('Authentication code could not be sent via ' . ($email ? 'e-mail' : 'SMS') . ' (customer ID: ' . $this->id . ')', LOG_WARNING);
            $this->error = trans('The login code could not be sent. Try again.');
            return false;
        }

        $this->save('session_authcode_attempts', 0);
        $this->save('session_authcode', $code);
        $this->save('session_authcode_dt', time());
        if ($email) {
            $at = strrpos($recipient, '@');
            $local = substr($recipient, 0, $at);
            $domain = substr($recipient, $at + 1);
            $lastDot = str_starts_with($domain, '[') ? false : strrpos($domain, '.');
            $name = $lastDot === false ? '' : substr($domain, 0, $lastDot);
            $maskedDomain = mb_strlen($name, 'UTF-8') > 2
                ? mb_substr($name, 0, 1, 'UTF-8') . '***' . mb_substr($name, -1, 1, 'UTF-8')
                : '***';
            $masked = (mb_strlen($local, 'UTF-8') > 2 ? mb_substr($local, 0, 1, 'UTF-8') : '')
                . '***@' . $maskedDomain . ($lastDot === false ? '' : substr($domain, $lastDot));
            $this->info = trans('Your one-time password has been sent to $a by email.', $masked);
        } else {
            $this->info = trans('Your one-time password has been sent via SMS to your phone number $a.', Utils::maskPhoneNumber($recipient));
        }
        return true;
    }

    private function pinAppContacts(): array
    {
        global $LMS;

        return $this->codeDeliveryContacts(
            $this->codeEmailAvailable($this->codeEmailSender()),
            (bool) $LMS->getCustomerSMSService()
        );
    }

    private function sendPinAppEnrollmentCode(int $customerId, string $channel, string $contact, #[\SensitiveParameter] string $code): bool
    {
        global $LMS;

        if (!$this->checkDeliveryLimits(USERPANEL_SMS_TYPE_CREDENTIAL_REMINDER, $customerId, email: $channel === 'mail')['allowed']) {
            return false;
        }
        $message = self::formatOneTimeCode($code);
        if ($channel === 'mail') {
            return $LMS->SendMail($contact, [
                'From' => '<' . $this->codeEmailSender() . '>',
                'To' => '<' . $contact . '>',
                'Subject' => trans('eBOK PIN recovery app setup'),
            ], $message, smtp_options: ['debug_level' => 0]) === MSG_SENT;
        }
        $options = $LMS->getCustomerSMSOptions() ?? [];
        $options['debug_phone'] = '';
        $result = $LMS->SendSMS($contact, $message, null, $options);
        $status = is_array($result) ? ($result['status'] ?? null) : $result;
        return in_array($status, [MSG_SENT, MSG_NEW], true);
    }

    private function pinAppEnrollmentState(#[\SensitiveParameter] array $customer): string
    {
        return hash_hmac(
            'sha256',
            "enrollment\0" . $customer['id'] . "\0" . $customer['divisionid'] . "\0"
            . $customer['pin'] . "\0" . $customer['pinlastchange'],
            $customer['app_key']['key']
        );
    }

    private function pinAppPendingIsCurrent(#[\SensitiveParameter] $pending, #[\SensitiveParameter] array $customer, array $contacts): bool
    {
        if (!is_array($pending) || $pending['until'] <= time() || empty($customer['app_key'])
            || !hash_equals($pending['pin_state'], $this->pinAppEnrollmentState($customer))) {
            return false;
        }
        foreach ($contacts as $contact) {
            if ($pending['channel'] === ($contact['email'] ? 'mail' : 'sms')
                && hash_equals($pending['recipient'], hash_hmac('sha256', $contact['address'], $customer['app_key']['key']))) {
                return true;
            }
        }
        return false;
    }

    public function managePinApp(#[\SensitiveParameter] array $post): array
    {
        $result = ['enabled' => false, 'qr' => null, 'verify_delivery' => false, 'delivery_channel' => null, 'channels' => [], 'error' => null];
        $customerId = (int) $this->id;
        if (!$this->islogged || !$customerId || !self::pinRecoveryTransportAllowed()) {
            return $result;
        }
        $customer = $this->getPinResetCustomer($customerId);
        if (empty($customer['app_key'])) {
            return $result;
        }
        $contacts = $this->pinAppContacts();
        $result['channels'] = array_unique(array_map(static fn ($contact) => $contact['email'] ? 'mail' : 'sms', $contacts));
        $result['enabled'] = !empty($customer['app_enabled']);
        if (!$result['enabled'] && !$contacts) {
            $result['has_saved_contact'] = (bool) $this->db->GetOne(
                "SELECT 1 FROM customercontacts WHERE customerid = ? AND (type & ?) > 0 AND contact <> '' LIMIT 1",
                [$customerId, CONTACT_EMAIL | CONTACT_MOBILE | CONTACT_LANDLINE]
            );
        }
        $action = $post['pin_app_action'] ?? null;
        $pending = $this->get('pin_app_pending');
        if (!$this->pinAppPendingIsCurrent($pending, $customer, $contacts)) {
            $pending = null;
            $this->remove('pin_app_pending');
        }
        $unavailable = trans('The authenticator app setup could not be changed.');
        $invalid = trans('Incorrect or expired PIN or one-time code.');

        if ($action !== null) {
            if (!$this->validatePostToken()) {
                $result['error'] = $unavailable;
                return $result;
            }
            if ($result['enabled'] && in_array($action, ['prepare_disable', 'disable'], true)) {
                $result['confirm_disable'] = true;
            }
            if ($action === 'prepare_disable') {
                return $result;
            }
            if ($action === 'restart') {
                $this->remove('pin_app_pending');
                return $result;
            }
            if (!$result['enabled'] && $pending === null && in_array($action, ['verify_delivery', 'confirm'], true)) {
                $result['error'] = trans('The setup session expired. Request a new code.');
                return $result;
            }
            $purpose = $action === 'disable' ? self::PIN_ATTEMPT_DISABLE : self::PIN_ATTEMPT_ENROLLMENT;
            if (!$this->reservePinAttempt($customerId, $purpose, $limited)) {
                $result['error'] = $limited ? trans('Too many attempts. Try again later.') : $unavailable;
                return $result;
            }
            if ($action === 'start' && !$result['enabled']) {
                $contact = $this->findCodeDeliveryContact($contacts, $post['contact'] ?? null);
                if ($contact === null) {
                    $result['error'] = trans('Enter an active contact saved on your account.');
                    return $result;
                }
                $channel = $contact['email'] ? 'mail' : 'sms';
                if (!self::matchesPIN($customer['pin'], $post['current_pin'] ?? null)) {
                    $result['error'] = trans('Incorrect current PIN!');
                    return $result;
                }
                $this->remove('pin_app_pending');
                $nonce = bin2hex(random_bytes(32));
                $code = sprintf('%06d', random_int(0, 999999));
                $key = $customer['app_key']['key'];
                $pending = [
                    'nonce' => $nonce,
                    'until' => time() + 300,
                    'pin_state' => $this->pinAppEnrollmentState($customer),
                    'channel' => $channel,
                    'recipient' => hash_hmac('sha256', $contact['address'], $key),
                    'delivery_hash' => hash_hmac('sha256', "delivery\0" . $nonce . "\0" . $code, $key),
                ];
                if (!$this->sendPinAppEnrollmentCode($customerId, $channel, $contact['address'], $code)) {
                    $result['error'] = trans('The setup code could not be sent.');
                    return $result;
                }
                $this->save('pin_app_pending', $pending);
            } elseif ($action === 'verify_delivery' && !$result['enabled'] && isset($pending['delivery_hash'])) {
                $code = $post['delivery_code'] ?? null;
                if (!is_string($code) || !preg_match('/^[0-9]{6}$/D', $code)
                    || !hash_equals($pending['delivery_hash'], hash_hmac(
                        'sha256',
                        "delivery\0" . $pending['nonce'] . "\0" . $code,
                        $customer['app_key']['key']
                    ))) {
                    $result['error'] = $invalid;
                } else {
                    unset($pending['delivery_hash']);
                    $pending['verified'] = true;
                    $pending['until'] = time() + 300;
                    $this->save('pin_app_pending', $pending);
                }
            } elseif ($action === 'confirm' || $action === 'disable') {
                $db = $this->db;
                $committed = false;
                if ($db->BeginTrans() === false) {
                    $result['error'] = $unavailable;
                    return $result;
                }
                try {
                    $locked = $this->getPinResetCustomer($customerId, true);
                    if ($locked && $action === 'disable' && !empty($locked['app_enabled'])) {
                        if (!self::matchesPIN($locked['pin'], $post['current_pin'] ?? null)) {
                            $result['error'] = trans('Incorrect current PIN!');
                            return $result;
                        }
                        $invalid = $unavailable;
                        $committed = $db->Execute(
                            'UPDATE up_pin_apps SET enabled = 0, nonce = ? WHERE customerid = ?',
                            [bin2hex(random_bytes(32)), $customerId]
                        ) === 1 && $db->CommitTrans() !== false;
                    } elseif ($locked && $action === 'confirm' && empty($locked['app_enabled']) && !empty($pending['verified'])
                        && $this->pinAppPendingIsCurrent($pending, $locked, $this->pinAppContacts())
                        && is_string($post['app_code'] ?? null)) {
                        $step = intdiv(time(), self::PIN_APP_PERIOD);
                        $candidate = array_replace($locked, [
                            'app_nonce' => $pending['nonce'], 'app_last_used_step' => -1, 'pinlastchange' => 0,
                        ]);
                        if ($this->pinAppMatches($candidate, $post['app_code'], $step)) {
                            $args = [$pending['nonce'], $step, $locked['app_key']['fingerprint'], $customerId];
                            $written = empty($locked['app_nonce'])
                                ? $db->Execute(
                                    'INSERT INTO up_pin_apps (nonce, last_used_step, key_fingerprint, customerid) VALUES (?, ?, ?, ?)',
                                    $args
                                )
                                : $db->Execute(
                                    'UPDATE up_pin_apps SET nonce = ?, last_used_step = ?, key_fingerprint = ?, enabled = 1 WHERE customerid = ?',
                                    $args
                                );
                            $committed = $written === 1 && $db->CommitTrans() !== false;
                        }
                    }
                } catch (mysqli_sql_exception $e) {
                    $committed = false;
                } finally {
                    if (!$committed) {
                        $db->RollbackTrans();
                    }
                }
                if ($committed) {
                    $this->remove('pin_app_pending');
                    $result['enabled'] = $action === 'confirm';
                    $result['activated'] = $result['enabled'];
                    $result['deactivated'] = $action === 'disable';
                    return $result;
                }
                $result['error'] = $invalid;
            }
        }
        if (!$result['enabled'] && isset($pending['delivery_hash'])) {
            $result['verify_delivery'] = true;
            $result['delivery_channel'] = $pending['channel'];
        } elseif (!$result['enabled'] && !empty($pending['verified'])) {
            $secret = $this->pinAppSecret($customerId, $pending['nonce'], $customer['app_key']['key']);
            $division = $this->db->GetRow('SELECT shortname, name FROM divisions WHERE id = ?', [$customer['divisionid']]);
            $issuer = trim(str_replace(':', ' ', $division['shortname'] ?? ''));
            if ($issuer === '') {
                $issuer = trim(str_replace(':', ' ', $division['name'] ?? ''));
            }
            if ($issuer === '') {
                $issuer = 'LMS eBOK';
            }
            $uri = (new \Lms\Google2FA\Google2FA())->getQRCodeUrl(
                $issuer,
                $issuer . ': ' . trans('Subscriber panel') . ' (' . $customerId . ')',
                $secret
            );
            $barcode = (new \Com\Tecnick\Barcode\Barcode())->getBarcodeObj('QRCODE', $uri, 192, 192, 'black', [24, 24, 24, 24]);
            $barcode->setBackgroundColor('white');
            $result['qr'] = base64_encode(strstr($barcode->getSvgCode(), '<svg'));
        }
        return $result;
    }

    public function resetPinWithApp($pinData): array
    {
        $result = ['app' => true, 'customerid' => null, 'error' => null, 'done' => false, 'pin_tip' => null];
        if (!is_array($pinData)) {
            return $result;
        }
        $result['error'] = trans('Invalid or expired code, or too many attempts. Please try again later.');
        $id = $pinData['customerid'] ?? null;
        $code = $pinData['code'] ?? null;
        if (!self::pinRecoveryTransportAllowed() || !is_string($id) || !preg_match('/^[0-9]{1,9}$/D', $id) || (int) $id < 1
            || !is_string($code) || !preg_match('/^[0-9]{6}$/D', $code) || !$this->reservePinAttempt((int) $id, self::PIN_ATTEMPT_APP)) {
            return $result;
        }
        return $this->applyPinReset((int) $id, $code, $pinData, $result);
    }

    private function pinRecoveryMessage(array $customer, string $pinResetUrl, string $body, string $separator, int $now): ?string
    {
        $recoveryCustomer = $this->getPinResetCustomer($customer['id']);
        $app = !empty($recoveryCustomer['app_enabled']);
        $step = intdiv($now, self::PIN_APP_PERIOD);
        $pinResetCode = !$recoveryCustomer ? null : ($app
            ? ($step > self::pinAppLastUsedStep($recoveryCustomer)
                ? $this->pinAppCode($recoveryCustomer, $step)
                : null)
            : ($this->getPinResetCodes($recoveryCustomer, $now)[0] ?? null));
        if ($pinResetCode === null) {
            return null;
        }

        $pinResetLink = $pinResetUrl . (str_contains($pinResetUrl, '?') ? '&' : '?') . 'pinreset='
            . ($app ? 'app' : $customer['id'] . '-' . $pinResetCode);
        if (strpos($body, '%link') === false && ($app || strpos($body, '%pin') === false)) {
            $body .= $separator . '%link';
        }
        if ($app && strpos($body, '%code') === false && strpos($body, '%pin') === false) {
            $body .= $separator . self::formatOneTimeCode('%code');
        }

        return strtr($body, [
            '%id' => $customer['id'],
            '%pin' => $app ? $pinResetCode : $pinResetLink,
            '%code' => $pinResetCode,
            '%link' => $pinResetLink,
            '%extid' => $customer['extid'] ?? '',
            '%login' => $customer['id'],
        ]);
    }

    private function getPinResetKey()
    {
        $key = $this->db->GetOne('SELECT keyvalue FROM dbinfo WHERE keytype = ?', ['deskey']);
        if (empty($key)) {
            $this->db->Execute(
                'INSERT INTO dbinfo (keytype, keyvalue) VALUES (?, ?)',
                ['deskey', Utils::randomBytes(24)]
            );
            $key = $this->db->GetOne('SELECT keyvalue FROM dbinfo WHERE keytype = ?', ['deskey']);
        }

        return empty($key) ? null : $key;
    }

    private function getPinResetCodes(array $customer, int $now): array
    {
        $validity = min(
            UserpanelPinRecoveryKeys::MAX_LINK_VALIDITY,
            intval(ConfigHelper::getConfig('userpanel.pin_reset_link_validity', 600))
        );
        if ($validity < 1) {
            return [];
        }

        $divisionKey = $customer['app_key'] ?? null;
        if ($divisionKey !== null) {
            // Derive a separate link key without sharing the authenticator's key domain.
            $key = hash_hmac('sha256', 'lms-userpanel-pin-link-v2', $divisionKey['key'], true);
        } else {
            $errors = count($this->db->GetErrors());
            if (UserpanelPinRecoveryKeys::path($this->db, (int) $customer['divisionid']) !== null
                || LMSDB::hasQueryErrors($this->db, $errors)) {
                return [];
            }
            $key = $this->getPinResetKey();
            if ($key === null) {
                return [];
            }
        }

        $google2fa = new Google2FA();
        $google2fa->setOneTimePasswordLength(10);
        $google2fa->setEnforceGoogleAuthenticatorCompatibility(false);
        $parts = [$customer['id'], $customer['pin'], $customer['pinlastchange']];
        // After disabling the app, previously issued email/SMS links must not revive.
        if (!empty($customer['app_nonce'])) {
            $parts[] = $customer['app_nonce'];
        }
        $secret = $google2fa->toBase32(hash_hmac(
            'sha256',
            implode("\0", $parts),
            $key,
            true
        ));

        $codes = [];
        $counter = intdiv($now, self::PIN_RESET_PERIOD);
        for ($i = 0; $i <= intdiv($validity, self::PIN_RESET_PERIOD); $i++) {
            $codes[] = $google2fa->oathTotp($secret, $counter - $i);
        }

        return $codes;
    }

    private function getPinResetCustomer($customerId, bool $forUpdate = false)
    {
        // Lock only the customer row; PostgreSQL cannot lock the nullable side
        // of a LEFT JOIN. All app state mutations take this same customer lock.
        $customer = $this->db->GetRow(
            'SELECT id, divisionid, pin, pinlastchange FROM customers WHERE id = ? AND deleted = 0'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            [$customerId]
        );
        if (!$customer) {
            return null;
        }
        $errors = count($this->db->GetErrors());
        $app = $this->db->GetRow(
            'SELECT nonce AS app_nonce, last_used_step AS app_last_used_step, enabled AS app_enabled, key_fingerprint
            FROM up_pin_apps WHERE customerid = ?',
            [$customerId]
        );
        $key = UserpanelPinRecoveryKeys::read($this->db, (int) $customer['divisionid'], $forUpdate);
        if (LMSDB::hasQueryErrors($this->db, $errors)) {
            return null;
        }
        $customer += $app ?: [];
        $customer['app_key'] = $key;
        // A rotation (or moving to an unconfigured division) makes the previous
        // enrollment inactive without deleting it or changing unrelated accounts.
        $customer['app_enabled'] = $key !== null && !empty($customer['app_enabled'])
            && ($customer['key_fingerprint'] ?? null) === $key['fingerprint'];
        return $customer;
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

        if (!self::pinRecoveryTransportAllowed() || !is_string($token)
            || !preg_match('/^([0-9]{1,9})-([0-9]{10})$/D', $token, $matches)
            || (int) $matches[1] < 1) {
            return $result;
        }

        $customerId = (int) $matches[1];
        if (!is_array($pinData)) {
            // A mail scanner or user preview must not check the code or spend the attempt quota.
            $result['customerid'] = $customerId;
            return $result;
        }

        if (!$this->reservePinAttempt($customerId, self::PIN_ATTEMPT_LINK)) {
            return $result;
        }
        $result['customerid'] = $customerId;
        return $this->applyPinReset($customerId, $matches[2], $pinData, $result);
    }

    private function isPinResetCodeValid($customer, string $code): bool
    {
        if (!$customer || !empty($customer['app_enabled'])) {
            return false;
        }

        foreach ($this->getPinResetCodes($customer, time()) as $validCode) {
            if (hash_equals($validCode, $code)) {
                return true;
            }
        }

        writesyslog(
            'Invalid PIN reset code for customer ID: ' . $customer['id'] . ', IP: ' . $this->quotaClientIp(),
            LOG_WARNING
        );

        return false;
    }

    private function applyPinReset($customerId, string $code, array $pinData, array $result): array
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
            $customer = $this->getPinResetCustomer($customerId, true);
            $app = !empty($result['app']);
            $step = intdiv(time(), self::PIN_APP_PERIOD);
            $validCode = $app
                ? $customer && !empty($customer['app_enabled'])
                    && $this->pinAppMatches($customer, $code, $step, self::PIN_APP_RECOVERY_STEPS)
                : $this->isPinResetCodeValid($customer, $code);
            if (!$validCode) {
                $result['customerid'] = null;
                return $result;
            }

            $divisionPolicy = true;
            ConfigHelper::setFilter($customer['divisionid']);
            $result['pin_tip'] = self::getPinRestrictionDescription();
            $result['error'] = self::validateNewPin($pinData['pin'] ?? null, $pinData['pin2'] ?? null);
            if ($result['error'] !== null) {
                return $result;
            }

            if (self::matchesPIN($customer['pin'], $pinData['pin'])) {
                $result['error'] = trans('New PIN should be different than old PIN!');
                return $result;
            }
            if (($app && $db->Execute(
                'UPDATE up_pin_apps SET last_used_step = ? WHERE customerid = ?',
                [$step, $customerId]
            ) !== 1)
                || $LMS->UpdateCustomerPIN($customerId, $pinData['pin'], false) === false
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

        $result['error'] = null;
        writesyslog('PIN has been reset for customer ID: ' . $customerId, LOG_INFO);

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

    public function getLoginContactPrompt()
    {
        return $this->get('session_auth_contact');
    }
}
