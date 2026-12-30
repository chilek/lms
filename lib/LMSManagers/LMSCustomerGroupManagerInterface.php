<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSCustomerGroupManagerInterface
 *
 */
interface LMSCustomerGroupManagerInterface
{
    public function CustomergroupWithCustomerGet($id);

    public function CustomergroupAdd($customergroupdata);

    public function CustomergroupUpdate($customergroupdata);

    public function CustomergroupDelete($id);

    public function CustomergroupExists($id);

    public function CustomergroupGetId($name);

    public function CustomergroupGetName($id);

    public function CustomergroupGetAll();

    public function CustomergroupGet($id, $network = null);

    public function CustomergroupGetList();

    public function CustomergroupGetForCustomer($id);

    public function GetGroupNamesWithoutCustomer($customerid);

    public function CustomerassignmentGetForCustomer($id);

    public function CustomerassignmentDelete($customerassignmentdata);

    public function CustomerassignmentAdd($customerassignmentdata);

    public function CustomerassignmentExist($groupid, $customerid);

    public function GetCustomerWithoutGroupNames($groupid, $network = null);

    public function getAllCustomerGroups();

    public function getExcludedCustomerGroups($userid);
}
