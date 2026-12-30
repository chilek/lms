<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 *
 */

if (!$this->ResourceExists('documentaddresses', LMSDB::RESOURCE_TYPE_TABLE)) {
    $this->Execute("CREATE TABLE documentaddresses (
        id serial PRIMARY KEY,
        docid integer NOT NULL REFERENCES documents (id) ON DELETE CASCADE ON UPDATE CASCADE,
        recipient_no integer DEFAULT NULL,
        address_id integer DEFAULT NULL REFERENCES addresses (id) ON DELETE CASCADE ON UPDATE CASCADE,
        ten varchar(50) DEFAULT NULL,
        type smallint DEFAULT NULL,
        UNIQUE (docid, recipient_no)
    )");
    $this->Execute("CREATE INDEX documentaddresses_address_id_idx ON documentaddresses (address_id)");
}

$dropColumns = [];
foreach ([1 => '', 2 => '2'] as $recipientNo => $suffix) {
    if (!$this->ResourceExists('documents.recipient_address_id' . $suffix, LMSDB::RESOURCE_TYPE_COLUMN)) {
        continue;
    }

    $this->Execute("INSERT INTO documentaddresses (docid, recipient_no, address_id, ten, type)
        SELECT id, $recipientNo, recipient_address_id$suffix, recipient_ten$suffix, recipient_type$suffix
        FROM documents d
        WHERE (recipient_address_id$suffix IS NOT NULL OR recipient_ten$suffix IS NOT NULL
            OR recipient_type$suffix IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM documentaddresses WHERE docid = d.id AND recipient_no = $recipientNo)");
    $dropColumns[] = "DROP COLUMN recipient_address_id$suffix";
    $dropColumns[] = "DROP COLUMN recipient_ten$suffix";
    $dropColumns[] = "DROP COLUMN recipient_type$suffix";
}

if ($dropColumns && !$this->GetErrorCount()) {
    $this->Execute('ALTER TABLE documents ' . implode(', ', $dropColumns));
}
