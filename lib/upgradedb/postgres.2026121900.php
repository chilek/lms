<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 */

$this->BeginTrans();

define('CONFIG_TYPE_AUTO_2026121900', 0);
define('CONFIG_TYPE_NONE_2026121900', 7);
define('CONFIG_TYPE_SECRET_2026121900', 13);

$secretConfigOptions = [
    ['callcenter', 'pass'],
    ['callcenter', 'password'],
    ['cashimport', 'password'],
    ['database', 'mail_db_password'],
    ['database', 'password'],
    ['documents', 'protection_password'],
    ['documents', 'send_zip_protection_password'],
    ['documents', 'smtp_pass'],
    ['dsn-handler', 'password'],
    ['finances', 'bgz_password'],
    ['google', 'apikey'],
    ['google', 'geocode_api_key'],
    ['google', 'maps_api_key'],
    ['invoices', 'protection_password'],
    ['ksef', 'certificate'],
    ['ksef', 'offline_password'],
    ['ksef', 'password'],
    ['mail', 'smtp_pass'],
    ['mail', 'smtp_password'],
    ['notes', 'protection_password'],
    ['notify', 'smtp_pass'],
    ['notify', 'smtp_password'],
    ['pesel', 'api_key'],
    ['phpui', 'default_radius_secret'],
    ['phpui', 'document_password'],
    ['phpui', 'googlemaps_api_key'],
    ['phpui', 'gusapi_key'],
    ['rt', 'imap_password'],
    ['rt', 'smtp_pass'],
    ['rt', 'smtp_password'],
    ['sendinvoices', 'lms_password'],
    ['sendinvoices', 'smtp_pass'],
    ['sendinvoices', 'smtp_password'],
    ['sidusis', 'api_token'],
    ['sms-customers', 'password'],
    ['sms', 'password'],
    ['userpanel', 'google_recaptcha_secret'],
];

foreach ($secretConfigOptions as $secretConfigOption) {
    $this->Execute(
        'UPDATE uiconfig SET type = ? WHERE section = ? AND var = ? AND type IN (?, ?)',
        [
            CONFIG_TYPE_SECRET_2026121900,
            $secretConfigOption[0],
            $secretConfigOption[1],
            CONFIG_TYPE_AUTO_2026121900,
            CONFIG_TYPE_NONE_2026121900,
        ]
    );
}

// Mail-related scripts can use arbitrary section names (e.g. --section).
$this->Execute(
    'UPDATE uiconfig SET type = ? WHERE var IN (?, ?, ?, ?) AND type IN (?, ?)',
    [
        CONFIG_TYPE_SECRET_2026121900,
        'imap_password',
        'password',
        'smtp_pass',
        'smtp_password',
        CONFIG_TYPE_AUTO_2026121900,
        CONFIG_TYPE_NONE_2026121900,
    ]
);

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026121900', 'dbversion']);

$this->CommitTrans();
