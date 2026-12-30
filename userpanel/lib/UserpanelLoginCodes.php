<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

trait UserpanelLoginCodes
{
    private function startLoginChallenge(): void
    {
        $this->deliverLoginCode();
    }

    private function handleLoginContact(array $form): bool
    {
        if (!$this->get('session_auth_contact')) {
            return false;
        }
        if (array_key_exists('contact', $form)) {
            $this->deliverLoginCode($form['contact'], true);
        }
        return true;
    }

    private function verifyLoginCode(string $code): bool
    {
        return $this->verifyDeliveredCode($code);
    }

    private function verifyDeliveredCode(string $code): bool
    {
        $expected = $this->get('session_authcode');
        return $expected !== null && time() - (int) $this->get('session_authcode_dt') < 300
            && hash_equals((string) $expected, $code);
    }

    public function getLoginCodeForm(): array
    {
        return $this->getDeliveryForm();
    }

    private function getDeliveryForm(): array
    {
        return [
            'authcode_required' => true,
            'login_contact_prompt' => $this->get('session_auth_contact'),
            'login_code_sent' => $this->get('session_authcode') !== null,
            'login_code_label' => trans('One-time password'),
            'login_code_email' => false,
            'login_code_sms' => false,
            'csrf_token' => $this->getPostToken(),
        ];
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

    private function clearLoginCode(): void
    {
        foreach (['session_authcode', 'session_authcode_dt', 'session_authcode_attempts',
            'session_auth_contact', 'session_auth_contact_started', 'session_auth_challenge'] as $key) {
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

    private function codeDeliveryContacts(bool $emailAvailable, bool $smsAvailable, ?int $customerId = null): array
    {
        if (!$emailAvailable && !$smsAvailable) {
            return [];
        }

        $rows = $this->db->GetAll(
            'SELECT cc.contact, cc.type FROM customercontacts cc
            JOIN customers c ON c.id = cc.customerid
            WHERE cc.customerid = ? AND c.deleted = 0 AND (cc.type & ?) > 0 AND (cc.type & ?) = 0
            ORDER BY cc.id',
            [$customerId ?? $this->id, CONTACT_EMAIL | CONTACT_MOBILE | CONTACT_LANDLINE, CONTACT_DISABLED]
        );
        $groups = [];
        foreach ($rows ?: [] as $row) {
            $email = (bool) ($row['type'] & CONTACT_EMAIL);
            if (!$email && !($row['type'] & (CONTACT_MOBILE | CONTACT_USERPANEL_LOGIN))) {
                continue;
            }
            $value = $this->normalizeCodeContact($row['contact'], $email);
            if ($value === '') {
                continue;
            }
            $group = ($row['type'] & CONTACT_USERPANEL_LOGIN) ?: ($row['type'] & CONTACT_NOTIFICATIONS);
            $key = ($email ? 'email:' : 'sms:') . $value;
            $groups[$email][$group][$key] ??= [
                'address' => trim($row['contact']),
                'email' => $email,
            ];
        }

        $contacts = [];
        foreach ([false => $smsAvailable, true => $emailAvailable] as $email => $available) {
            if ($available) {
                $contacts += $groups[$email][CONTACT_USERPANEL_LOGIN]
                    ?? $groups[$email][CONTACT_NOTIFICATIONS] ?? $groups[$email][0] ?? [];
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

    private function deliverLoginCode($requested = null, bool $manual = false, ?string $channel = null): void
    {
        global $LMS;

        $sender = $this->codeEmailSender();
        $emailAvailable = $channel !== 'sms' && $this->loginEmailAvailable($sender);
        $smsAvailable = $channel !== 'email' && (bool) $LMS->getCustomerSMSService();
        $contacts = $this->codeDeliveryContacts($emailAvailable, $smsAvailable);
        if (!$contacts) {
            $smsNotConfigured = $channel !== 'email' && !$smsAvailable && $this->codeDeliveryContacts(false, true);
            writesyslog(($smsNotConfigured
                ? 'Login denied: SMS service not configured'
                : 'Login denied: no contact available for sending a login code') . ' (customer ID: ' . $this->id . ')', LOG_WARNING);
            if ($channel !== null) {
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
            $this->remove('session_auth_challenge');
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
                    'Subject' => trans('Userpanel login code'),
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
            $maskedDomain = mb_strlen($name) > 2
                ? mb_substr($name, 0, 1) . '***' . mb_substr($name, -1, 1)
                : '***';
            $masked = (mb_strlen($local) > 2 ? mb_substr($local, 0, 1) : '')
                . '***@' . $maskedDomain . ($lastDot === false ? '' : substr($domain, $lastDot));
            $this->info = trans('Your one-time password has been sent to $a by email.', $masked);
        } else {
            $this->info = trans('Your one-time password has been sent via SMS to your phone number $a.', Utils::maskPhoneNumber($recipient));
        }
        return true;
    }
}
