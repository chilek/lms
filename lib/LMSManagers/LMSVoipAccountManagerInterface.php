<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSVoipAccountManagerInterface
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
interface LMSVoipAccountManagerInterface
{
    public function getVoipAccountList($order = 'login,asc', $search = null, $sqlskey = 'AND');

    public function voipAccountSet($id, $access = -1);

    public function voipAccountSetU($id, $access = false);

    public function voipAccountAdd($voipaccountdata);

    public function voipAccountExists($id);

    public function getVoipAccountOwner($id);

    public function getVoipAccount($id);

    public function getVoipAccountIDByLogin($login);

    public function getVoipAccountIDByPhone($phone);

    public function getVoipAccountLogin($id);

    public function deleteVoipAccount($id);

    public function voipAccountUpdate($voipaccountdata);

    public function getCustomerVoipAccounts($id, $extid = null, $serviceproviderid = null);

    public function getVoipBillings(array $a);

    public function getVoipTariffs();

    public function getVoipTariffRuleGroups();
}
