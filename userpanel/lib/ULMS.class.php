<?php

/*
 *  LMS version 1.11-git
 *
 *  (C) Copyright 2001-2017 LMS Developers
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
 *
*/

use \Lms\KSeF\KSeF;

// Extending LMS class for Userpanel-specific functions
class ULMS extends LMS
{
    public function SendMail(
        $recipients,
        $headers,
        $body,
        $files = null,
        $persist = null,
        #[\SensitiveParameter] $smtp_options = null
    ) {
        $smtp_options = $smtp_options ?? [];
        foreach ([
            'host' => 'smtp_host',
            'user' => 'smtp_username',
            'pass' => 'smtp_password',
            'auth' => 'smtp_auth_type',
            'secure' => 'smtp_secure',
            'from_name' => 'mail_sender_name',
        ] as $option => $key) {
            if (!isset($smtp_options[$option])) {
                $value = $option === 'pass' ? $this->DB->GetOne(
                    'SELECT keyvalue FROM dbinfo WHERE keytype = ?',
                    [self::USERPANEL_SMTP_PASSWORD_KEY]
                ) : null;
                if ($value === null || $value === false || $value === '') {
                    $value = ConfigHelper::getConfig('userpanel.' . $key);
                }
                if ($value !== null && $value !== '') {
                    $smtp_options[$option] = $option === 'auth' && $value === 'true' ? true : $value;
                }
            }
        }
        return parent::SendMail($recipients, $headers, $body, $files, $persist, $smtp_options);
    }

    private function getUserpanelSMSService(): string
    {
        return (string) ConfigHelper::getConfig('userpanel.sms_service', '');
    }

    public function getSMSService(): string
    {
        $service = $this->getUserpanelSMSService();
        return $service !== '' ? $service : parent::getSMSService();
    }

    public function getCustomerSMSOptions()
    {
        $options = parent::getCustomerSMSOptions();
        $service = $this->getUserpanelSMSService();
        if ($service !== '') {
            $options['service'] = $service;
        }
        return $options;
    }

    public function getCustomerSMSService(): string
    {
        return (string) ($this->getCustomerSMSOptions()['service'] ?? $this->getSMSService());
    }

    public function docnumber($id)
    {
        if ($doc = $this->DB->GetRow('SELECT number, cdate, numberplans.template
					FROM documents
					LEFT JOIN numberplans ON (numberplanid = numberplans.id)
					WHERE documents.id = ?', array($id))) {
            return docnumber(array(
                'number' => $doc['number'],
                'template' => $doc['template'],
                'cdate' => $doc['cdate'],
            ));
        } else {
            return null;
        }
    }

    public function GetCustomer($id, $short = false)
    {
        if (($result = $this->DB->GetRow(
            'SELECT c.*,
                ' . $this->DB->Concat('UPPER(c.lastname)', "' '", 'c.name') . ' AS customername,
                d.shortname AS division,
                d.label AS division_label
            FROM customeraddressview c
            LEFT JOIN divisions d ON d.id = c.divisionid
            WHERE c.id = ?',
            array($id)
        ))) {
            if (!$short) {
                $result['balance'] = $this->GetCustomerBalance($result['id']);

                if (ConfigHelper::checkConfig('invoices.show_all_accounts')
                    || ConfigHelper::checkConfig('invoices.show_only_alternative_accounts')) {
                    $result['accounts'] = $this->DB->GetAllByKey(
                        'SELECT id, contact AS account, name
                        FROM customercontacts WHERE customerid = ? AND (type & ?) = ? ORDER BY id',
                        'id',
                        array($id, CONTACT_BANKACCOUNT | CONTACT_INVOICES | CONTACT_DISABLED, CONTACT_BANKACCOUNT | CONTACT_INVOICES)
                    );
                } else {
                    $result['accounts'] = array();
                }

                if (ConfigHelper::checkConfig('invoices.show_only_alternative_accounts') && !empty($result['accounts'])) {
                    $result['bankaccount'] = null;
                } else {
                    $result['bankaccount'] = bankaccount($result['id']);
                }

                $result['contacts'] = $this->DB->GetAllByKey(
                    'SELECT id, contact AS phone, name, type
					FROM customercontacts WHERE customerid = ? AND (type & ?) > 0 AND (type & ?) = 0
					ORDER BY id',
                    'id',
                    array($id, CONTACT_MOBILE | CONTACT_FAX | CONTACT_LANDLINE, CONTACT_DISABLED)
                );
                $result['emails'] = $this->DB->GetAllByKey(
                    'SELECT id, contact AS email, name, type
					FROM customercontacts WHERE customerid = ? AND (type & ?) > 0 AND (type & ?) = 0
					ORDER BY id',
                    'id',
                    array($id, CONTACT_EMAIL | CONTACT_DISABLED, CONTACT_DISABLED)
                );
                $result['ims'] = $this->DB->GetAllByKey(
                    'SELECT id, contact AS uid, name, type
					FROM customercontacts WHERE customerid = ? AND (type & ?) > 0 AND (type & ?) = 0
					ORDER BY id',
                    'id',
                    array($id, CONTACT_IM | CONTACT_DISABLED, CONTACT_DISABLED)
                );

                $result['consents'] = $this->getCustomerConsents($id);
                $result['addresses'] = $this->getCustomerAddresses($id);
            }

            return $result;
        } else {
            return null;
        }
    }

    public function UpdateCustomerPIN($id, #[\SensitiveParameter] $pin, bool $updateSession = true)
    {
        $unsecure_pin_validity = intval(ConfigHelper::getConfig(
            'customers.unsecure_pin_validity',
            ConfigHelper::getConfig(
                'phpui.unsecure_pin_validity',
                0,
                true
            ),
            true
        ));

        $newpin = $unsecure_pin_validity ? password_hash($pin, PASSWORD_DEFAULT) : $pin;

        try {
            $res = $this->DB->Execute(
                'UPDATE customers
                    SET pin = ?, pinlastchange = ?NOW?
                WHERE id = ?',
                [$newpin, $id],
                sensitive: true
            );
        } catch (mysqli_sql_exception $e) {
            // Do not expose a driver's exception for a credential write.
            return false;
        }

        if ($res !== 1) {
            return false;
        }
        if ($updateSession) {
            $_SESSION['session_passwd'] = $pin;
        }

        return $res;
    }

    public function GetCustomerMessage($id)
    {
        return $this->DB->GetOne('SELECT message FROM customers WHERE id=?', array($id));
    }

    public function GetCustomerTickets($id)
    {
        $sql = 'SELECT * FROM rttickets WHERE customerid = ? AND deleted = 0';
        $params = array($id);
        $sources = Utils::filterIntegers(explode(';', (string) ConfigHelper::getConfig('userpanel.visible_ticket_sources')));
        if ($sources) {
            $sql .= ' AND source IN ?';
            $params[] = $sources;
        }
        if (ConfigHelper::getConfig('userpanel.tickets_from_selected_queues')) {
            $queues = Utils::filterIntegers(explode(';', (string) ConfigHelper::getConfig('userpanel.queues')));
            if ($queues) {
                $sql .= ' AND queueid IN ?';
                $params[] = $queues;
            }
        }
        $tickets = $this->DB->GetAll($sql . ' ORDER BY createtime DESC', $params);
        if (!empty($tickets)) {
            foreach ($tickets as &$ticket) {
                $ticket['queuename'] = $this->DB->GetOne('SELECT name FROM rtqueues WHERE id = ?', array($ticket['queueid']));
                $ticket['lastmod'] = $this->DB->GetOne(
                    'SELECT MAX(createtime) FROM rtmessages WHERE ticketid = ?',
                    array($ticket['id'])
                );
            }
        }
        return $tickets;
    }

    public function GetTicketContents($id, $short = false)
    {
        global $RT_STATES;

        $ticket = $this->DB->GetRow('SELECT rttickets.id, rttickets.id AS ticketid, queueid, rtqueues.name AS queuename,
				    requestor, state, owner, customerid, cause, source, priority, '
                    .$this->DB->Concat('UPPER(customers.lastname)', "' '", 'customers.name').' AS customername,
				    vusers.name AS ownername, createtime, resolvetime, subject
				FROM rttickets
				LEFT JOIN rtqueues ON (queueid = rtqueues.id)
				LEFT JOIN vusers ON (owner = vusers.id)
				LEFT JOIN customers ON (customers.id = customerid)
				WHERE rttickets.id = ? AND rttickets.deleted = 0', array($id));

        if (empty($ticket)) {
            return null;
        }

        $ticket['categories'] = $this->DB->GetAllByKey('SELECT categoryid AS id, c.name
			FROM rtticketcategories tc
			JOIN rtcategories c ON c.id = tc.categoryid
			WHERE ticketid = ?', 'id', array($id));
        $ticket['categorynames'] = empty($ticket['categories']) ? array() : array_map(function ($elem) {
                return $elem['name'];
        }, $ticket['categories']);

        $ticket['messages'] = $this->DB->GetAll('SELECT rtmessages.id AS id, mailfrom, subject, body, createtime, '
                    .$this->DB->Concat('UPPER(customers.lastname)', "' '", 'customers.name').' AS customername,
				    userid, vusers.name AS username, customerid, contenttype
				FROM rtmessages
				LEFT JOIN customers ON (customers.id = customerid)
				LEFT JOIN vusers ON (vusers.id = userid)
				WHERE ticketid = ? AND rtmessages.type = ? AND rtmessages.deleted = 0
				ORDER BY createtime DESC', array($id, RTMESSAGE_REGULAR));

        $ticket['messages'] = $ticket['messages'] ?: array();
        foreach ($ticket['messages'] as &$message) {
            $message['attachments'] = array();
            $attachments = $this->DB->GetAll(
                'SELECT filename, contenttype, cid FROM rtattachments WHERE messageid = ?',
                array($message['id'])
            );
            if ($attachments) {
                foreach ($attachments as $attachment) {
                    if (empty($attachment['cid'])) {
                        $message['attachments'][] = $attachment;
                    } elseif ($message['contenttype'] == 'text/html') {
                        $message['body'] = str_ireplace(
                            '"CID:' . $attachment['cid'] . '"',
                            '"?m=helpdesk&amp;f=attachment&amp;cid=' . rawurlencode($attachment['cid'])
                                . '&amp;msgid=' . intval($message['id']) . '"',
                            $message['body']
                        );
                    }
                }
            }
            if ($message['contenttype'] == 'text/html') {
                $message['body'] = Utils::removeInsecureHtml($message['body']);
            }
        }

        $ticket['status'] = $RT_STATES[$ticket['state']];
        $ticket['queuename'] = $this->DB->GetOne('SELECT name FROM rtqueues WHERE id = ?', array($ticket['queueid']));
        $ticket['lastmod'] = $this->DB->GetOne('SELECT MAX(createtime) FROM rtmessages WHERE ticketid = ?', array($id));

        [$ticket['requestoremail']] = sscanf($ticket['requestor'], "<%[^>]");

        return $ticket;
    }

    public function GetCustomerNodes($customerid, $count = null)
    {
        $nodes = parent::GetCustomerNodes($customerid);

        if (empty($nodes)) {
            return array();
        }

        $nodelocks = $this->DB->GetAll(
            'SELECT
                nl.*
            FROM nodelocks nl
            WHERE nl.disabled = ?
                AND nl.nodeid IN ?',
            array(
                0,
                Utils::array_column($nodes, 'id'),
            )
        );

        foreach ($nodes as &$node) {
            $nodeid = $node['id'];

            if (!isset($node['locks'])) {
                $node['locks'] = array();
            }

            if (empty($nodelocks)) {
                continue;
            }

            foreach ($nodelocks as $lock) {
                if ($lock['nodeid'] == $nodeid) {
                    $days = array();
                    for ($i = 0; $i < 7; $i++) {
                        $days[$i] = $lock['days'] & (1 << $i);
                    }
                    $lock['days'] = $days;
                    $node['locks'][$lock['id']] = $lock;
                }
            }
        }
        unset($node);

        return $nodes;
    }

    public function isKsefDocument($docid)
    {
        $expectedKSeFStatuses = ConfigHelper::checkConfig('ksef.offline_support') ? [0, 200] : [200];

        return $this->DB->GetOne(
            'SELECT
                d.id
            FROM documents d
            JOIN customers c ON c.id = d.customerid
            LEFT JOIN ksefdocuments kd ON kd.docid = d.id AND kd.status IN ?
            LEFT JOIN ksefconfig kc ON kc.divisionid = d.divisionid
            WHERE d.id = ?
                AND (
                    kc.boundarydate IS NULL
                    OR d.cdate < kc.boundarydate
                    OR (
                        EXISTS (SELECT 1 FROM uiconfig WHERE section = ? AND disabled = ? LIMIT 1)
                        AND (
                            c.type = ?
                            OR (
                                c.type = ?
                                AND COALESCE(kc.allconsumers, 0) = ?
                                AND NOT EXISTS (SELECT 1 FROM customerconsents cc WHERE cc.customerid = d.customerid AND cc.type = ?)
                            )
                        )
                    ) OR kd.status IN ?
                )',
            [
                $expectedKSeFStatuses,
                $docid,
                'ksef',
                0,
                CTYPES_COMPANY,
                CTYPES_PRIVATE,
                0,
                CCONSENT_KSEF_INVOICE,
                $expectedKSeFStatuses,
            ]
        );
    }
}
