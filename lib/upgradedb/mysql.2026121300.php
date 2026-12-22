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

if (!$this->ResourceExists('divisions.userpanel_pin_key_path', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE divisions ADD COLUMN userpanel_pin_key_path text DEFAULT NULL');
}

if (!$this->ResourceExists('up_pin_apps', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("CREATE TABLE up_pin_apps (
        customerid int(11) NOT NULL PRIMARY KEY,
        nonce varchar(64) NOT NULL,
        enabled smallint NOT NULL DEFAULT 1,
        key_fingerprint varchar(32) DEFAULT NULL,
        last_used_step bigint NOT NULL,
        FOREIGN KEY (customerid) REFERENCES customers (id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
}

if (!$this->ResourceExists('up_pin_app_attempts', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("CREATE TABLE up_pin_app_attempts (
        customerid integer NOT NULL,
        ip varchar(45) NOT NULL,
        dt bigint NOT NULL,
        purpose smallint NOT NULL DEFAULT 0
    ) ENGINE=InnoDB");
}

// Installations that ran an earlier draft may already have either table.
if (!$this->ResourceExists('up_pin_apps.key_fingerprint', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE up_pin_apps ADD COLUMN key_fingerprint varchar(32) DEFAULT NULL');
}
if (!$this->ResourceExists('up_pin_app_attempts.purpose', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute('ALTER TABLE up_pin_app_attempts ADD COLUMN purpose smallint NOT NULL DEFAULT 0');
}

// Preserve configured paths before removing the draft table.
if ($this->ResourceExists('up_pin_app_keys.key_path', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute("UPDATE divisions d
        JOIN up_pin_app_keys k ON k.divisionid = d.id
        SET d.userpanel_pin_key_path = k.key_path
        WHERE d.userpanel_pin_key_path IS NULL AND k.key_path IS NOT NULL");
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

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026121300', 'dbversion']);

$this->CommitTrans();
