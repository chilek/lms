<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

self::addLanguageFunctions(
    self::SYSTEM_FUNCTION,
    array(
        'check_zip' => function ($zip) {
            return preg_match('/^[1-9][0-9]{4}$/', $zip);
        },
        'check_ten' => function ($ten) {
            return preg_match('/^CZ[0-9]{8,10}$/', $ten);
        },
        'check_ssn' => function ($ssn) {
            return preg_match('/^[0-9]{6}\/[0-9]{3,4}$/', $ssn);
        },
        'check_regon' => function ($regon) {
            return preg_match('/^[0-9]{8,10}$/', $regon);
        },
        'check_icn' => function ($icn) {
            return preg_match('/^[1-9][0-9]{8}$/', $icn);
        },
        'bankaccount' => function ($id, $account = null, $country_code = false) {
            return ($country_code && strpos($account, 'CZ') !== 0 ? 'CZ' : '') . iban_account('CZ', 22, $id, $account);
        },
        'check_bankaccount' => function ($account) {
            if (strpos($account, 'CZ') === 0) {
                $account = substr($account, 2);
            }
            return iban_check_account('CZ', 22, $account);
        },
        'format_bankaccount' => function ($account, $country_code = false) {
            if ($country_code) {
                return preg_replace('/(....)(....)(....)(....)(....)(....)/i', '${1} ${2} ${3} ${4} ${5} ${6}', $account);
            } else {
                return preg_replace('/(..)(....)(....)(....)(....)(....)/i', '${1} ${2} ${3} ${4} ${5} ${6}', $account);
            }
        },
        'format_ten' => function ($ten, $country_code = false) {
            if ($country_code) {
                $ten = preg_replace('/[ \-]/', '', $ten);
            }
            /*
            if (strpos($ten, 'CZ') === 0) {
                $ten = substr($ten, 2);
            }
            return ($country_code ? 'CZ' : '') . $ten;
            */
            return $ten;
        },
        'getHolidays' => function ($year = null) {
            return array();
        },
        /*!
         * \brief Generate random postcode
         *
         * \return string
         */
        'generateRandomPostcode' => function () {
            return random_int(1, 9) . sprintf("%04d", random_int(0, 9999));
        },
        'get_currency_value' => function ($currency, $date = null) {
            return exchangeratesapi_get_currency_value($currency, $date);
        },
    )
);
