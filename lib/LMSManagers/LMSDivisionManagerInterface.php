<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSDivisionManagerInterface
 *
 */
interface LMSDivisionManagerInterface
{
    public static function setCurrentDivision($division);

    public static function getCurrentDivision();

    public function GetDivision($id);

    public function GetDivisionByName($name);

    public function getDivisionIdByShortName($shortname);

    public function GetDivisions($params = array());

    public function getDivisionList($params = array());

    public function AddDivision($division);

    public function DeleteDivision($id);

    public function UpdateDivision($division);

    public function checkDivisionsAccess($params);
}
