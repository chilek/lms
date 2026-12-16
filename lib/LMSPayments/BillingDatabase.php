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

namespace Lms\Payments;

final class BillingDatabase
{
    private bool $transactionActive = false;

    public function __construct(private \LMSDBInterface $db)
    {
    }

    private function rollbackIfActive(): void
    {
        if ($this->transactionActive) {
            $this->transactionActive = false;
            if ($this->db->RollbackTrans() === false) {
                echo 'Unable to roll back billing transaction.' . PHP_EOL;
            }
        }
    }

    private function failRead(): never
    {
        echo 'Unable to read billing data.' . PHP_EOL;
        $this->rollbackIfActive();
        exit(1);
    }

    // LMS manager methods and GetLastInsertID() may perform queries internally.
    // Check only errors added by this operation, excluding successful debug entries.
    public function checkedOperation(callable $operation): mixed
    {
        try {
            $errorCount = count($this->db->GetErrors());
            $result = $operation();
            foreach (array_slice($this->db->GetErrors(), $errorCount) as $error) {
                if ($error['error'] !== 'DEBUG: NOERROR') {
                    $this->failRead();
                }
            }
            return $result;
        } catch (\Throwable $exception) {
            $this->rollbackIfActive();
            throw $exception;
        }
    }

    private function read(string $query, ?array $params, callable $fetch): mixed
    {
        return $this->checkedOperation(function () use ($query, $params, $fetch) {
            // Execute returns false on failure and can return 0 for an empty result.
            if ($this->db->Execute($query, $params) === false) {
                $this->failRead();
            }
            // Fetch the existing result without executing the query again.
            return $fetch();
        });
    }

    public function readRows(string $query, ?array $params = null): ?array
    {
        return $this->read($query, $params, fn () => $this->db->GetAll());
    }

    public function readRowsByKey(string $query, string $key, ?array $params = null): ?array
    {
        return $this->read($query, $params, fn () => $this->db->GetAllByKey(null, $key));
    }

    public function readRow(string $query, ?array $params = null): array|false|null
    {
        return $this->read($query, $params, fn () => $this->db->GetRow());
    }

    public function readValue(string $query, ?array $params = null): mixed
    {
        return $this->read($query, $params, fn () => $this->db->GetOne());
    }

    public function lastInsertId(?string $table = null): mixed
    {
        $id = $this->checkedOperation(fn () => $this->db->GetLastInsertID($table));
        if ($id === false || $id === null) {
            $this->failRead();
        }
        return $id;
    }

    public function begin(): void
    {
        if ($this->db->BeginTrans() === false) {
            echo 'Unable to start billing transaction.' . PHP_EOL;
            exit(1);
        }
        $this->transactionActive = true;
        if (!$this->db->DeferCustomerBalanceUpdates()) {
            $message = 'Another billing run is in progress or the customer balance lock could not be acquired.';
            echo $message . PHP_EOL;
            writesyslog($message, LOG_ERR);
            $this->rollbackIfActive();
            exit(1);
        }
    }

    public function executeUpdate(string $sql, ?array $params = null): void
    {
        if ($this->db->Execute($sql, $params) === false) {
            $this->rollbackIfActive();
            echo 'Billing update failed.' . PHP_EOL;
            exit(1);
        }
    }

    public function finish(bool $test): void
    {
        if (!$test) {
            $errorCount = count($this->db->GetErrors());
            if (!$this->db->RefreshDeferredCustomerBalances()) {
                echo 'Unable to refresh deferred customer balances.' . PHP_EOL;
                foreach (array_slice($this->db->GetErrors(), $errorCount) as $error) {
                    if ($error['error'] !== 'DEBUG: NOERROR') {
                        echo $error['error'] . PHP_EOL;
                    }
                }
                $this->rollbackIfActive();
                exit(1);
            }
        }
        if (($test ? $this->db->RollbackTrans() : $this->db->CommitTrans()) === false) {
            echo 'Unable to finish billing transaction.' . PHP_EOL;
            exit(1);
        }
        $this->transactionActive = false;
    }
}
