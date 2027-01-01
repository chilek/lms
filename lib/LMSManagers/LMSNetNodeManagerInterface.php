<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

interface LMSNetNodeManagerInterface
{
    public function GetNetNode($id);

    public function GetNetNodeName($id);

    public function GetNetNodes();

    public function GetNetNodeList($search = array(), $order = 'name,asc');

    public function NetNodeAdd($netnodedata);

    public function NetNodeExists($id);

    public function NetNodeDelete($id, bool $ownTransaction = true);

    public function NetNodeUpdate($netnodedata);

    public function GetCustomerNetNodes($id);
}
