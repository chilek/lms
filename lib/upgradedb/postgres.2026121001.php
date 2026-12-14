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

if (!$this->ResourceExists('up_ticket_preview_tokens', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute(<<<'SQL'
CREATE TABLE up_ticket_preview_tokens (
    token varchar(64) NOT NULL,
    ticketid integer NOT NULL
        CONSTRAINT up_ticket_preview_tokens_ticketid_fkey REFERENCES rttickets (id) ON DELETE CASCADE,
    customerid integer NOT NULL
        CONSTRAINT up_ticket_preview_tokens_customerid_fkey REFERENCES customers (id) ON DELETE CASCADE,
    queueid integer NOT NULL,
    source smallint NOT NULL,
    expires bigint NOT NULL,
    PRIMARY KEY (token)
);
CREATE INDEX up_ticket_preview_ticket_idx ON up_ticket_preview_tokens (ticketid);
CREATE INDEX up_ticket_preview_expires_idx ON up_ticket_preview_tokens (expires)
SQL
    );
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026121001', 'dbversion']);

$this->CommitTrans();
