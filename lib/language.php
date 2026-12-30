<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

Localisation::init();

function uptimef($ts)
{
    return Localisation::callUiFunction('uptimef', $ts);
}

function to_words($num, $power = 0, $powsuffix = '', $short_version = 0)
{
    return Localisation::callUiFunction('to_words', $num, $power, $powsuffix, $short_version);
}

function check_zip($zip)
{
    return Localisation::CallSystemFunction('check_zip', $zip);
}

function check_ten($ten)
{
    return Localisation::CallSystemFunction('check_ten', $ten);
}

function check_ksef_internal_id($ksef_internal_id)
{
    return Localisation::CallSystemFunction('check_ksef_internal_id', $ksef_internal_id);
}

function check_ssn($ssn)
{
    return Localisation::CallSystemFunction('check_ssn', $ssn);
}

function check_regon($regon)
{
    return Localisation::CallSystemFunction('check_regon', $regon);
}

function check_icn($icn)
{
    return Localisation::CallSystemFunction('check_icn', $icn);
}

function bankaccount($id, $account = null, $country_code = false)
{
    return Localisation::CallSystemFunction('bankaccount', $id, $account, $country_code);
}

function check_bankaccount($account)
{
    return Localisation::CallSystemFunction('check_bankaccount', $account);
}

function format_bankaccount($account, $country_code = false)
{
    return Localisation::CallSystemFunction('format_bankaccount', $account, $country_code);
}

function format_ten($ten, $country_code = false)
{
    if (empty($ten)) {
        return $ten;
    } else {
        $formattedTen = Localisation::CallSystemFunction('format_ten', $ten, $country_code);

        if (empty($formattedTen)) {
            $formattedTen = $ten;
        }

        return $formattedTen;
    }
}

function getHolidays($year = null)
{
    return Localisation::CallSystemFunction('getHolidays', $year);
}

function generateRandomPostcode()
{
    return Localisation::CallSystemFunction('generateRandomPostcode');
}

function get_currency_value($currency, $date = null)
{
    return Localisation::CallSystemFunction('get_currency_value', $currency, $date);
}
