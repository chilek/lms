<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSNetworkManagerInterface
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
interface LMSNetworkManagerInterface
{
    public function NetworkExists($id);

    public function NetworkSet($id, $disabled = -1);

    public function SplitNetworkInHalf(int $netid) : int;

    public function IsIPFree($ip, $netid = 0);

    public function IsIPInNetwork($ip, $netid);

    public function IsIPGateway($ip);

    public function GetPrefixList();

    public function NetworkAdd($netadd);

    public function NetworkDelete($id);

    public function GetNetworkName($id);

    public function getNetworkParams($id);

    public function GetNetworks($with_disabled = true);

    public function GetNetIDByIP($ipaddr);

    public function GetUnlinkedNodes();

    public function GetNetDevIPs($id);

    public function GetNetworkList(array $search);

    public function IsIPValid($ip, $checkbroadcast = false, $ignoreid = 0);

    public function NetworkOverlaps($network, $mask, $hostid, $ignorenet = 0);

    public function NetworkShift($netid, $network = '0.0.0.0', $mask = '0.0.0.0', $shift = 0);

    public function NetworkUpdate($networkdata);

    public function NetworkCompress($id, $shift = 0);

    public function NetworkRemap($src, $dst);

    public function MoveHostsBetweenNetworks($src, $dst);

    public function GetNetworkRecord($id, $page = 0, $plimit = 4294967296, $firstfree = false);

    public function ScanNodes();

    public function GetNetworkPageForIp($netid, $ip);

    public function GetPublicNetworkID($netid);

    public function getFirstFreeAddress($netid);

    public function GetVlanList($params = array());

    public function GetVlanInfo($id);

    public function AddVlan($args);

    public function DeleteVlan($id);

    public function UpdateVlan($args);
}
