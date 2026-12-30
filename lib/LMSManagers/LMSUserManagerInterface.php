<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSUserManagerInterface
 *
 */
interface LMSUserManagerInterface
{
    public function setUserPassword($id, $passwd, $net = false);

    public function forcePasswordChange($id);

    public function SetUserAuthentication($id, $twofactorauth, $twofactorauthsecretkey);

    public function getUserName($id = null);

    public function getUserNames($params = array());

    public function getUserNamesIndexedById();

    public function getUserList($params = array());

    public function getUsers($params = array());

    public function getUserIDByLogin($login);

    public function userAdd($user);

    public function userDelete($id);

    public function userExists($id);

    public function userAccess($id, $access);

    public function checkUserAccess($id);

    public function getUserInfo($id, $details = true);

    public function userUpdate($user);

    public function getUserRights($id);

    public function PasswdExistsInHistory($id, $passwd);

    public function checkPassword($password, $net = false);

    public function isUserNetworkPasswordSet($id);
}
