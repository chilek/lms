<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSHelpdeskManagerInterface
 *
 */
interface LMSHelpdeskManagerInterface
{

    public function GetQueue($id, $short = false);

    public function GetQueueContents(array $params);

    public function GetUserRightsRT($user, $queue, $ticket = null);

    public function getUserTicketStatisticsQueues(): array;

    public function collectUserTicketStatistics(array $queues, $start, $end, callable $record);

    public function GetQueueList(array $params);

    public function GetQueueNames();

    public function GetMyQueues();

    public function QueueExists($id);

    public function GetQueueIdByName($queue);

    public function GetQueueVerifier($id);

    public function GetQueueName($id);

    public function GetFavoriteQueues();

    public function GetQueueEmail($id);

    public function GetQueueStats($id, $deleted_tickets = true);

    public function GetCategory($id);

    public function GetUserRightsToCategory($user, $category, $ticket = null);

    public function GetCategoryList($stats = true);

    public function GetCategoryStats($id);

    public function CategoryExists($id);

    public function GetCategoryIdByName($category);

    public function GetCategoryName($id);

    public function GetUserCategories($userid = null);

    public function RTStats();

    public function GetQueueByTicketId($id);

    public function GetEventsByTicketId($id);

    public function GetQueueNameByTicketId($id);

    public function TicketExists($id);

//  public function SaveTicketMessageAttachments($ticketid, $messageid, $files);

    public function TicketMessageAdd($message, $files = null);

    public function TicketAdd($ticket, $files = null);

    public function GetLastMessageID();

    public function LimitQueuesToUserpanelEnabled($queuelist, $queueid);

    public function GetTicketContents($id, $short = false);

    public function GetMessage($id);

    public function GetFirstMessage($ticketid);

    public function GetLastMessage($ticketid);

    public function TicketChange($ticketid, array $props);

    ///public function GetTicketMessages($ticketid);

    ///public function GetTicketMessageAttachments($messageid);

    ///public function GetTicketCategories($ticketid);

    public function changeTicketWatching($ticketid, $watching);

    public function GetQueueCategories($queueid);

    public function ReplaceNotificationSymbols($text, array $params);

    public function ReplaceNotificationCustomerSymbols($text, array $params);

    public function NotifyUsers(array $params);

    public function TicketNotifyUsers(array $params);

    public function CleanupTicketLastView();

    public function MarkQueueAsRead($queueid);

    public function MarkTicketAsRead($ticketid);

    public function MarkTicketAsUnread($ticketid);

    public function GetIndicatorStats();

    public function DetermineSenderEmail($user_email, $queue_email, $ticket_email, $forced_order = null);

    public function GetTicketRequestorMail($ticketid);

    public function GetTicketRequestorPhone($ticketid);

    public function CheckTicketAccess($ticketid, $rights = 0, $requireAll = false);

    public function GetRelatedTickets($ticketid);

    public function GetSimilarOpenTickets(array $params);

    public function GetChildTickets($ticketid);

    public function getTickets($ticketids);

    public function GetTicketParentID($ticketid);

    public function IsTicketLoop($ticketid, $parentid);

    public function GetRTSmtpOptions($config_section = 'rt');

    public function CopyQueuePermissions($src_userid, $dst_userid);

    public function CopyCategoryPermissions($src_userid, $dst_userid);

    public function TicketIsAssigned($ticketid);

    public function getTicketImageGalleries(&$ticket);

    public function cleanupTicketSubject($subject);

    public function isCategoryAssignedToTicket($categoryid, $ticketid);

    public function assignCategoryToTicket($categoryid, $ticketid);

    public function deleteTicket($ticketid, $persistent = true);

    public function getDivisionIdByTicketId($ticketid);
}
