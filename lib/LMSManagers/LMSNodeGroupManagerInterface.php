<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSNodeGroupManagerInterface
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
interface LMSNodeGroupManagerInterface
{
    public function GetNodeGroupNames();

    public function GetNodeGroupNamesByNode($nodeid);

    public function GetNodeGroupNamesWithoutNode($nodeid);

    public function GetNodesWithoutGroup($groupid, $network = null);

    public function GetNodesWithGroup($groupid, $network = null);

    public function GetNodeGroup($id, $network = null);

    public function CompactNodeGroups();

    public function getNodeGroupIdByName($group_name);

    public function addNodeGroupAssignment(array $params);

    public function deleteNodeGroupAssignment(array $params);
}
