<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSEventManagerInterface
 *
 */
interface LMSEventManagerInterface
{
    public function GetTimetableRange();

    public function EventAdd($event);

    public function EventUpdate($event);

    public function EventDelete($id);

    public function GetEvent($id);

    public function GetEventList(array $params);

    public function EventSearch($search, $order = 'date,asc', $simple = false);

    public function GetCustomerIdByTicketId($id);

    public function EventOverlaps(array $params);

    public function AssignUserToEvent($id, $userid);

    public function UnassignUserFromEvent($id, $userid);

    public function MoveEvent($id, $delta);

    public function checkUserEventPermission(int|string $eventId): bool;
}
