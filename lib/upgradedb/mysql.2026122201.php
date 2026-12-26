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

if (!$this->ResourceExists('ksefconfig.retrydelay', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute("ALTER TABLE ksefconfig ADD COLUMN retrydelay int(11)");
    $this->Execute("UPDATE ksefconfig SET retrydelay = 3600");
    $this->Execute("ALTER TABLE ksefconfig MODIFY COLUMN retrydelay int(11) NOT NULL");
}

if (!$this->ResourceExists('documents.mdate', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute("ALTER TABLE documents ADD COLUMN mdate int(16) NOT NULL DEFAULT 0");
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", array('2026122201', 'dbversion'));

$this->CommitTrans();
