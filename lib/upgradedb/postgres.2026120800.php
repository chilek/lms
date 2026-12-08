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

if (!$this->ResourceExists('up_sms_attempts', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("
        CREATE SEQUENCE up_sms_attempts_id_seq;
        CREATE TABLE up_sms_attempts (
            id integer DEFAULT nextval('up_sms_attempts_id_seq'::text) NOT NULL,
            type smallint NOT NULL,
            customerid integer DEFAULT NULL
                CONSTRAINT up_sms_attempts_customerid_fkey REFERENCES customers (id) ON DELETE CASCADE ON UPDATE CASCADE,
            ip varchar(50) NOT NULL,
            dt bigint NOT NULL,
            PRIMARY KEY (id)
        );
        CREATE INDEX up_sms_attempts_customerid_idx ON up_sms_attempts (customerid);
        CREATE INDEX up_sms_attempts_ip_idx ON up_sms_attempts (ip);
        CREATE INDEX up_sms_attempts_dt_idx ON up_sms_attempts (dt)
    ");
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026120800', 'dbversion']);

$this->CommitTrans();
