<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 *
 */

if (!$this->ResourceExists('logmessagedata.sensitive', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE logmessagedata ADD `sensitive` tinyint NOT NULL DEFAULT 0');
}

// Preserve the sensitive field dictionary in use when this migration was introduced.
$this->Execute(
    "UPDATE logmessagedata SET `sensitive` = 1
        WHERE LOWER(REPLACE(REPLACE(name, '_', ''), '-', '')) IN ?
            OR (LOWER(REPLACE(REPLACE(name, '_', ''), '-', '')) = 'value' AND logmessageid IN (SELECT id FROM logmessages WHERE resource = ?))",
    [[
        'passwd',
        'password',
        'netpasswd',
        'netpassword',
        'pin',
        'twofactorauthsecretkey',
        'authcode',
        'otp',
        'totp',
        'secret',
        'secretkey',
        'privatekey',
        'passphrase',
        'token',
        'apikey',
        'accesstoken',
        'refreshtoken',
        'clientsecret',
        'sessiontoken',
        'pintoken',
        'sharedsecret',
    ], SYSLOG::RES_UICONF]
);
