<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace Lms\SYSLOG;

use RuntimeException;
use SYSLOG;

class SyslogDatabaseProvider implements SyslogProviderInterface
{
    public $DB;
    private $userid;
    private $module;
    private $transid = 0;

    public function __construct($DB)
    {
        $this->DB = $DB;
    }

    private function insert(string $query, #[\SensitiveParameter] array $params, bool $sensitive = false): void
    {
        try {
            $result = $this->DB->Execute($query, $params, $sensitive);
        } catch (\Throwable $e) {
            if (!$sensitive) {
                throw $e;
            }
            throw new RuntimeException('Unable to write audit record');
        }
        if ($result <= 0) {
            throw new RuntimeException('Unable to write audit record');
        }
    }

    public function newTransaction($module, $userid): void
    {
        $this->module = $module;
        $this->userid = $userid;
        $this->transid = 0;
    }

    public function addMessage(int $resource, int $operation, array $data, array $keys): void
    {
        if (empty($this->transid)) {
            $this->insert(
                'INSERT INTO logtransactions (time, userid, module) VALUES(?NOW?, ?, ?)',
                [$this->userid, $this->module]
            );
            $this->transid = $this->DB->GetLastInsertID('logtransactions');
            if (!$this->transid) {
                throw new RuntimeException('Missing audit transaction ID');
            }
        }

        $this->insert(
            'INSERT INTO logmessages (transactionid, resource, operation) VALUES(?, ?, ?)',
            [$this->transid, $resource, $operation]
        );
        $id = $this->DB->GetLastInsertID('logmessages');
        if (!$id) {
            throw new RuntimeException('Missing audit message ID');
        }

        foreach ($keys as $key) {
            $this->insert(
                'INSERT INTO logmessagekeys (logmessageid, name, value) VALUES(?, ?, ?)',
                [$id, $key['name'], $key['value']]
            );
        }
        // SENSITIVE is a reserved word in MariaDB.
        $sensitiveColumn = $this->DB->GetDbType() === \LMSDB::POSTGRESQL ? '"sensitive"' : '`sensitive`';
        foreach ($data as $property) {
            $sensitive = !empty($property['sensitive']) || SYSLOG::isSensitiveProperty($resource, $property['name']);
            $this->insert(
                "INSERT INTO logmessagedata (logmessageid, name, value, $sensitiveColumn) VALUES(?, ?, ?, ?)",
                [$id, $property['name'], $property['value'], $sensitive ? 1 : 0],
                $sensitive
            );
        }
    }
}
