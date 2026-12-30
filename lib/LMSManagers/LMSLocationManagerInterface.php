<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSLocationManagerInterface
 *
 */
interface LMSLocationManagerInterface
{
    public function UpdateCountryState($zip, $stateid);

    public function GetCountryStates();

    public function getCountryStateIdByName($state_name);

    public function GetCountries();

    public function GetCountryName($id);

    public function DeleteAddress($address_id);

    public function InsertAddress($args);

    public function InsertCustomerAddress($customer_id, $args);

    public function UpdateAddress($args);

    public function SetAddress($args);

    public function UpdateCustomerAddress($customer_id, $args);

    public function ValidAddress($args);

    public function CopyAddress($address_id);

    public function GetAddress($address_id);

    public function GetCustomerAddress($customer_id, $type = BILLING_ADDRESS);

    public function getRecipientTen($address_id);

    public function getEntityType($address_id);

    public function TerytToLocation($terc, $simc, $ulic);

    public function getCoordinatesForAddress($params);

    public function GetZipCode(array $params);

    public function GetCitiesWithSections();

    public function getCountryCodeById($countryid);

    public function isTerritState($state);

    public function isCityWithStreets($cityid);
}
