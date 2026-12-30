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
            return preg_match('/^[0-9]{6}$/', $zip);
        },
        'check_ten' => function ($ten) {
            return true;
        },
        'check_ssn' => function ($ssn) {
            $ssn = str_replace(array('-','/',' ',"\t","\n"), '', $ssn);

            if (!is_numeric($ssn) || strlen($ssn) < 13) {
                return false;
            }

            return true;
        },
        'check_regon' =>  function ($regon) {
            return true;
        },
        'check_icn' => function ($icn) {
            return true;
        },
        'bankaccount' => function ($id, $account = null, $country_code = false) {
            return ($country_code && strpos($account, 'RO') !== 0 ? 'RO' : '') . iban_account('RO', 22, $id, $account);
        },
        'check_bankaccount' => function ($account) {
            if (strpos($account, 'RO') === 0) {
                $account = substr($account, 2);
            }
            return iban_check_account('RO', 22, $account);
        },
        'format_bankaccount' => function ($account, $country_code = false) {
            return $account;
        },
        'format_ten' => function ($ten, $country_code = false) {
            if ($country_code) {
                $ten = preg_replace('/[ \-]/', '', $ten);
            }
            /*
            if (strpos($ten, 'RO') === 0) {
                $ten = substr($ten, 2);
            }
            return ($country_code ? 'RO' : '') . $ten;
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
            return sprintf("%06d", random_int(0, 999999));
        },
        'get_currency_value' => function ($currency, $date = null) {
            return exchangeratesapi_get_currency_value($currency, $date);
        },
    )
);
