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

// Older fresh installs used 255 characters; the 2022121500 upgrade used 256.
if ($this->ResourceExists('users.trustedhosts.varchar(255)', LMSDB::RESOURCE_TYPE_COLUMN_TYPE)) {
    // PostgreSQL cannot change the type of a column referenced by these views.
    $vusers = $this->GetOne("SELECT pg_get_viewdef('vusers'::regclass)");
    $vallusers = $this->GetOne("SELECT pg_get_viewdef('vallusers'::regclass)");

    $this->Execute("DROP VIEW vallusers, vusers");
    $this->Execute("ALTER TABLE users ALTER COLUMN trustedhosts TYPE varchar(256)");
    $this->Execute("CREATE VIEW vusers AS " . $vusers);
    $this->Execute("CREATE VIEW vallusers AS " . $vallusers);
}

// Recreate the foreign key with the correct column, regardless of its previous definition.
$this->Execute("ALTER TABLE rttickets DROP CONSTRAINT IF EXISTS rttickets_parentid_fkey");
$this->Execute("UPDATE rttickets SET parentid = NULL
    WHERE parentid IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rttickets p WHERE p.id = rttickets.parentid)");
$this->Execute("ALTER TABLE rttickets ADD CONSTRAINT rttickets_parentid_fkey FOREIGN KEY (parentid) REFERENCES rttickets (id) ON DELETE SET NULL ON UPDATE CASCADE");

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026120700', 'dbversion']);

$this->CommitTrans();
