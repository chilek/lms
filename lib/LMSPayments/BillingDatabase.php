<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 *
 */

namespace Lms\Payments;

final class BillingDatabase
{
    private bool $transactionActive = false;
    private bool $deferredCustomerBalances = false;
    private bool $cdrImportLocked = false;

    public function __construct(private \LMSDBInterface $db, private \LMS $lms)
    {
    }

    public function rollback(): void
    {
        if ($this->transactionActive) {
            $this->transactionActive = false;
            if ($this->db->RollbackTrans() === false) {
                echo 'Unable to roll back billing transaction.' . PHP_EOL;
                return;
            }
            $this->releaseCdrImportLock();
        }
    }

    public function lockCdrImport(): void
    {
        $this->checkedOperation(function () {
            if (!$this->db->LockByHandle(LOCK_VOIP_CDR_IMPORT, \LMSDB::LOCK_SESSION)) {
                throw new \RuntimeException('Unable to lock the CDR importer for VoIP package renewal.');
            }
            $this->cdrImportLocked = true;
        });
    }

    private function releaseCdrImportLock(): void
    {
        if ($this->cdrImportLocked) {
            $this->db->UnLockByHandle(LOCK_VOIP_CDR_IMPORT);
            $this->cdrImportLocked = false;
        }
    }

    private function failRead(): never
    {
        echo 'Unable to read billing data.' . PHP_EOL;
        $this->rollback();
        exit(1);
    }

    public function checkedOperation(callable $operation): mixed
    {
        try {
            $errorCount = $this->db->GetErrorCount();
            $result = $operation();
            if ($this->db->GetErrorCount() > $errorCount) {
                $this->failRead();
            }
            return $result;
        } catch (\Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    private function read(string $query, ?array $params, callable $fetch): mixed
    {
        return $this->checkedOperation(function () use ($query, $params, $fetch) {
            if ($this->db->Execute($query, $params) === false) {
                $this->failRead();
            }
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

    public function begin(bool $deferCustomerBalances = true): void
    {
        if ($this->db->BeginTrans() === false) {
            echo 'Unable to start billing transaction.' . PHP_EOL;
            exit(1);
        }
        $this->transactionActive = true;
        if ($deferCustomerBalances && !$this->lms->DeferCustomerBalanceUpdates()) {
            $message = 'Another billing run is in progress or the customer balance lock could not be acquired.';
            echo $message . PHP_EOL;
            writesyslog($message, LOG_ERR);
            $this->rollback();
            exit(1);
        }
        $this->deferredCustomerBalances = $deferCustomerBalances;
    }

    public function executeUpdate(string $sql, ?array $params = null): void
    {
        if ($this->db->Execute($sql, $params) === false) {
            $this->rollback();
            echo 'Billing update failed.' . PHP_EOL;
            exit(1);
        }
    }

    public function finish(bool $test): void
    {
        if (!$test && $this->deferredCustomerBalances) {
            $errorCount = $this->db->GetErrorCount();
            $diagnosticCount = count($this->db->GetErrors());
            if (!$this->lms->RefreshDeferredCustomerBalances() || $this->db->GetErrorCount() > $errorCount) {
                echo 'Unable to refresh deferred customer balances.' . PHP_EOL;
                foreach (array_slice($this->db->GetErrors(), $diagnosticCount) as $error) {
                    if (empty($error['success'])) {
                        echo $error['error'] . PHP_EOL;
                    }
                }
                $this->rollback();
                exit(1);
            }
        }
        if (($test ? $this->db->RollbackTrans() : $this->db->CommitTrans()) === false) {
            echo 'Unable to finish billing transaction.' . PHP_EOL;
            $this->rollback();
            exit(1);
        }
        $this->transactionActive = false;
        $this->releaseCdrImportLock();
    }
}
