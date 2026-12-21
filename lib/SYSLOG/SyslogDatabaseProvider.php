<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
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
 *  $Id$
 */

namespace Lms\SYSLOG;

use RuntimeException;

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

    private function insert(string $query, array $params): void
    {
        if ($this->DB->Execute($query, $params) <= 0) {
            throw new RuntimeException('Unable to write audit record');
        }
    }

    public function newTransaction($module, $userid): void
    {
        $this->module = $module;
        $this->userid = $userid;
        $this->transid = 0;
    }

    public function addMessage($resource, $operation, array $data, array $keys): void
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
        foreach ($data as $property) {
            $this->insert(
                'INSERT INTO logmessagedata (logmessageid, name, value) VALUES(?, ?, ?)',
                [$id, $property['name'], $property['value']]
            );
        }
    }
}
