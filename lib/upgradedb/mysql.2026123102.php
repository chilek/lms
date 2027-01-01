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
        id int(11) NOT NULL AUTO_INCREMENT,
        docid int(11) NOT NULL,
        recipient_no int(11) DEFAULT NULL,
        address_id int(11) DEFAULT NULL,
        ten varchar(50) DEFAULT NULL,
        type smallint DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY documentaddresses_docid_recipient_no_key (docid, recipient_no),
        KEY documentaddresses_address_id_idx (address_id),
        CONSTRAINT documentaddresses_docid_fkey
            FOREIGN KEY (docid) REFERENCES documents (id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT documentaddresses_address_id_fkey
            FOREIGN KEY (address_id) REFERENCES addresses (id) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB");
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

foreach (['recipient_address_id_fk', 'documents_recipient_address_id_fkey',
    'documents_recipient_address_id2_fkey'] as $constraint) {
    if ($this->ResourceExists('documents.' . $constraint, LMSDB::RESOURCE_TYPE_CONSTRAINT)) {
        array_unshift($dropColumns, 'DROP FOREIGN KEY ' . $constraint);
    }
}

if ($dropColumns && !$this->GetErrorCount()) {
    $this->Execute('ALTER TABLE documents ' . implode(', ', $dropColumns));
}
