<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSNetDevManagerInterface
 *
 */
interface LMSNetDevManagerInterface
{
    public function GetNetDevLinkedNodes($id);

    public function NetDevLinkNode($id, $devid, $link = null);

    public function ValidateNetDevLink($dev1, $dev2, $link = null);

    public function SetNetDevLinkType($dev1, $dev2, $link = null);

    public function IsNetDevLink($dev1, $dev2);

    public function NetDevLink($dev1, $dev2, $link);

    public function NetDevUnLink($dev1, $dev2);

    public function NetDevUpdate($data);

    public function NetDevAdd($data);

    public function DeleteNetDev($id);

    public function NetDevDelLinks($id);

    public function GetNetDev($id);

    public function GetNotConnectedDevices($id);

    public function GetNetDevNames();

    public function GetNetDevName($id);

    public function addNetDevMac($params);

    public function updateNetDevMac($params);

    public function delNetDevMac($macid);

    public function getNetDevMac($macid);

    public function getNetDevMacs($netdevid, $main = null);

    public function getNetDevByMac($mac);

    public function getNetDevsMacLabels();

    public function getNetDevMacLabels($netdevid);

    public function getNetDevOwner($id);

    public function GetNetDevList($order = 'name,asc', $search = array());

    public function GetNetDevConnectedNames($id);

    public function GetNetDevLinkType($dev1, $dev2);

    public function CountNetDevLinks($id);

    public function GetNetDevIDByNode($id);

    public function NetDevExists($id);

    public function GetProducers();

    public function GetModels($producerid = null);

    public function GetModelList($pid = null);

    public function getNetDevTypes();

    public function GetRadioSectors($netdevid, $technology = 0);

    public function AddRadioSector($netdevid, array $radiosector);

    public function DeleteRadioSector($id);

    public function UpdateRadioSector($id, array $radiosector);

    public function GetManagementUrls($type, $id);

    public function AddManagementUrl($type, $id, array $url);

    public function DeleteManagementUrl($type, $id);

    public function updateManagementUrl($type, $id, array $url);

    public function getNetDevCustomerAssignments($netdevid, $assignments);

    public function getNetDevOwnerByNodeId($nodeid);

    public function getNetDevPorts($netdevid);
}
