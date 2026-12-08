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

if (!$this->ResourceExists('up_pin_tokens', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("
        CREATE SEQUENCE up_pin_tokens_id_seq;
        CREATE TABLE up_pin_tokens (
            id integer DEFAULT nextval('up_pin_tokens_id_seq'::text) NOT NULL,
            customerid integer NOT NULL
                CONSTRAINT up_pin_tokens_customerid_fkey REFERENCES customers (id) ON DELETE CASCADE ON UPDATE CASCADE,
            token varchar(64) NOT NULL,
            expires bigint NOT NULL,
            PRIMARY KEY (id),
            CONSTRAINT up_pin_tokens_token_ukey UNIQUE (token)
        );
        CREATE INDEX up_pin_tokens_customerid_idx ON up_pin_tokens (customerid)
    ");
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026120801', 'dbversion']);

$this->CommitTrans();
