<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */


$this->BeginTrans();

if (!$this->ResourceExists('logmessages_transactionid_id_idx', LMSDB::RESOURCE_TYPE_INDEX)) {
    $this->Execute("CREATE INDEX logmessages_transactionid_id_idx ON logmessages (transactionid, id)");
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026123100', 'dbversion']);

$this->CommitTrans();
