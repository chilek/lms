<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 *
 */

if (!$this->ResourceExists('up_pin_apps', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("CREATE TABLE up_pin_apps (
        customerid integer NOT NULL PRIMARY KEY REFERENCES customers (id) ON DELETE CASCADE,
        nonce varchar(64) NOT NULL,
        enabled smallint NOT NULL DEFAULT 1,
        key_fingerprint varchar(32) DEFAULT NULL,
        last_used_step bigint NOT NULL
    )");
}

if (!$this->ResourceExists('up_pin_app_attempts', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("CREATE TABLE up_pin_app_attempts (
        customerid integer NOT NULL,
        ip varchar(45) NOT NULL,
        dt bigint NOT NULL,
        purpose smallint NOT NULL DEFAULT 0
    )");
}

// Installations that ran an earlier draft may already have either table.
if (!$this->ResourceExists('up_pin_apps.key_fingerprint', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE up_pin_apps ADD COLUMN key_fingerprint varchar(32) DEFAULT NULL');
}
if (!$this->ResourceExists('up_pin_app_attempts.purpose', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE up_pin_app_attempts ADD COLUMN purpose smallint NOT NULL DEFAULT 0');
}

// Remove configuration left by an earlier draft; the key is now set in lms.ini.
if ($this->ResourceExists('divisions.userpanel_pin_key_path', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE divisions DROP COLUMN userpanel_pin_key_path');
}
$this->Execute('DROP TABLE IF EXISTS up_pin_app_keys');

if ($this->ResourceExists('up_pin_apps.key_revision', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE up_pin_apps DROP COLUMN key_revision');
}

foreach ([
    'up_pin_app_attempts_customer_idx' => 'customerid, dt',
    'up_pin_app_attempts_ip_idx' => 'ip, dt',
    'up_pin_app_attempts_dt_idx' => 'dt',
] as $index => $columns) {
    if (!$this->ResourceExists($index, LMSDB::RESOURCE_TYPE_INDEX)) {
        $this->Execute("CREATE INDEX $index ON up_pin_app_attempts ($columns)");
    }
}

$this->Execute('DROP TABLE IF EXISTS up_pin_tokens');
$this->Execute('DROP SEQUENCE IF EXISTS up_pin_tokens_id_seq');
