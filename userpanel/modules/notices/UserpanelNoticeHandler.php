<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class UserpanelNoticeHandler
{
    private $db;
    private $smarty;
    private $customerid;
    private static $instance = null;

    public function __construct($db, $smarty, $customerid)
    {
        $this->db = $db;
        $this->smarty = $smarty;
        $this->customerid = $customerid;
        self::$instance = $this;
    }

    public static function getInstance()
    {
        return self::$instance;
    }

    public static function formatBody($body, $type)
    {
        return $type === 'text/html' ? Utils::removeInsecureHtml($body)
            : nl2br(htmlspecialchars((string) $body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }

    public function getUrgentNotice()
    {
        $notice = $this->db->GetRow(
            'SELECT
                m.contenttype,
                m.subject,
                m.cdate,
                (CASE WHEN mi.body IS NULL THEN m.body ELSE mi.body END) AS body,
                m.type,
                mi.id,
                mi.messageid,
                mi.destination,
                mi.status
                FROM messageitems mi
                JOIN messages m ON m.id = mi.messageid
                WHERE m.id = mi.messageid
                    AND m.type = ?
                    AND mi.status = ?
                    AND mi.customerid = ?
                ORDER BY m.cdate ASC
                LIMIT 1',
            array(MSG_USERPANEL_URGENT, MSG_SENT, $this->customerid)
        );

        if (!empty($notice)) {
            $notice['body'] = self::formatBody($notice['body'], $notice['contenttype']);
            $notice['attachments'] = array();

            $attachments = $this->db->GetAll(
                'SELECT
                    c.messageid,
                    f.*
                FROM filecontainers c
                JOIN files f ON f.containerid = c.id
                WHERE c.messageid = ?',
                array(
                    $notice['messageid'],
                )
            );
            if (!empty($attachments)) {
                foreach ($attachments as $attachment) {
                    $notice['attachments'][$attachment['id']] = $attachment;
                }
            }
        }

        return $notice;
    }

    public function getUnreadNotices()
    {
        return $this->db->GetOne(
            'SELECT COUNT(*)
        FROM messages m
        JOIN messageitems mi ON mi.messageid = m.id
        WHERE m.type IN (?, ?)
            AND mi.status = ?
            AND mi.customerid = ?
            AND mi.lastreaddate = 0
        ',
            array(MSG_USERPANEL, MSG_USERPANEL_URGENT, MSG_SENT, $this->customerid)
        );
    }

    public function markNoticeAsRead($id)
    {
        $this->db->Execute(
            'UPDATE messageitems SET lastreaddate = ?NOW? WHERE id = ? AND customerid = ?
                AND messageid IN (SELECT id FROM messages WHERE type IN ?)',
            array(
                $id,
                $this->customerid,
                array(MSG_USERPANEL, MSG_USERPANEL_URGENT),
            )
        );
    }

    public function markNoticeAsDelivered($id)
    {
        $this->db->Execute(
            'UPDATE messageitems SET status = ?, lastdate = ?NOW? WHERE id = ? AND customerid = ?
                AND messageid IN (SELECT id FROM messages WHERE type IN ?)',
            array(
                MSG_DELIVERED,
                $id,
                $this->customerid,
                array(MSG_USERPANEL, MSG_USERPANEL_URGENT),
            )
        );
    }
}
