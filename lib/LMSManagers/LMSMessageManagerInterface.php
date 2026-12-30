<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSMessageManagerInterface
 *
 */
interface LMSMessageManagerInterface
{
    public function checkUserMessagePermission(int|string $messageId): bool;

    public function GetMessages($customerid, $limit = null);

    public function MessageTemplateExists($type, $name);

    public function AddMessageTemplate($type, $name, $subject, $helpdesk_queues, $helpdesk_message_types, $message, $contenttype = 'text', array $attachments = array());

    public function UpdateMessageTemplate($id, $type, $name, $subject, $helpdesk_queues, $helpdesk_message_types, $message, $contenttype = 'text', array $attachments = array(), array $attachments_to_delete = array());

    public function DeleteMessageTemplates(array $ids);

    public function GetMessageTemplateAttachments($templateid);

    public function GetMessageTemplates($type = 0);

    public function GetMessageTemplatesByQueueAndType($queueid, $type);

    public function GetMessageList(array $params);

    public function addMessage(array $params);

    public function updateMessageItems(array $params);

    public function getSingleMessage($id, $details = false);
}
