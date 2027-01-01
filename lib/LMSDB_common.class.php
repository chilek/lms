<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

// here should be always the newest version of database!
define('DBVERSION', '2026123100');

/**
 *
 * Database access layer abstraction for LMS. LMSDB drivers should extend this
 * class.
 *
 * @package LMS
 */
abstract class LMSDB_common implements LMSDBInterface
{
    /** @var string LMS version * */
    protected $_version = DBVERSION;

    /** @var string LMS revision * */
    protected $_revision = '$Revision$';

    /** @var boolean Driver load state. Should be changed by driver after successful loading. */
    protected $_loaded = false;

    /** @var string Database engine type * */
    protected $_dbtype = 'NONE';

    /** @var resource|null Database link * */
    protected $_dblink = null;

    /** @var string|null Database host * */
    protected $_dbhost = null;

    /** @var string|null Database user * */
    protected $_dbuser = null;

    /** @var string|null Database name * */
    protected $_dbname = null;

    /** @var boolean Query error * */
    protected $_error = false;

    /** @var string|null Database query * */
    protected $_query = null;

    /** @var resource|null Query result * */
    protected $_result = null;

    protected $_connection_error = null;

    /** @var array Query errors * */
    protected $errors = array();

    /** @var boolean Debug flag * */
    protected $debug = false;

    protected $_warnings = true;

    private $_upgrade_errors = array();

    /**
     * True while UpgradeDb() holds the migration transaction.
     * BeginTrans() and CommitTrans() from the script are then ignored.
     *
     * @var bool|null
     */
    private $_upgrade_transaction = null;

    protected $sqlQueryTime = 0;

    private $transactionActive = false;
    private $commitCallbacks = [];
    protected $locks;

    public function __construct()
    {
        $this->locks = [
            LMSDB::LOCK_TRANSACTION => [
            ],
            LMSDB::LOCK_SESSION => [
            ],
        ];
    }

    /**
     * Connects to database.
     *
     * @param string $dbhost
     * @param string $dbuser
     * @param string $dbpasswd
     * @param string $dbname
     * @return boolean
     */
    public function Connect($dbhost, $dbuser, $dbpasswd, $dbname)
    {

        register_shutdown_function(array($this, '_driver_shutdown'));

        $this->_connection_error = null;
        set_error_handler(function ($errno, $errstr) {
            $this->_connection_error = $errstr;
        });

        try {
            $connected = $this->_driver_connect($dbhost, $dbuser, $dbpasswd, $dbname);
        } finally {
            restore_error_handler();
        }

        if ($connected) {
            return $this->_dblink;
        }

        $this->errors[] = array(
            'query' => 'database connect',
            'error' => $this->_driver_geterror(),
        );
        return false;
    }

    /**
     * Disconnects from database.
     *
     * @return bool
     */
    public function Destroy()
    {
        return $this->_driver_disconnect();
    }

    /**
     * Executes sql query.
     *
     * @param string $query
     * @param array $inputarray
     * @param bool $sensitive Do not include bound values or driver errors in diagnostics.
     * @return int|false
     */
    public function Execute($query, #[\SensitiveParameter] ?array $inputarray = null, bool $sensitive = false)
    {
        if ($this->debug) {
            $start = microtime(true);
        }

        try {
            $result = $this->_driver_execute($this->_query_parser($query, $inputarray));
        } finally {
            if ($sensitive) {
                $this->_query = $query;
            }
        }
        if (!$result) {
            $this->errors[] = array(
                'query' => $this->_query,
                'error' => $sensitive ? 'Sensitive SQL statement failed' : $this->_driver_geterror(),
            );
            if ($sensitive) {
                return false;
            }
        } elseif ($this->debug) {
            $sqlQueryTime =  microtime(true) - $start;

            if ($this->debug & LMSDB::DEBUG_DETAILS) {
                $this->errors[] = array(
                    'query' => $this->_query,
                    'error' => 'DEBUG: NOERROR',
                    'success' => true,
                    'time' => $sqlQueryTime,
                );
            }

            $this->sqlQueryTime += $sqlQueryTime;
        }

        return $this->_driver_affected_rows();
    }

    /**
     * Executes multiple queries delimited by semicollon.
     *
     * @param string $query
     * @param array $inputarray
     * @return int|false
     */
    public function MultiExecute($query, ?array $inputarray = null)
    {
        if ($this->debug) {
            $start = microtime(true);
        }

        if (!$this->_driver_multi_execute($this->_query_parser($query, $inputarray))) {
            $this->errors[] = array(
                'query' => $this->_query,
                'error' => $this->_driver_geterror(),
            );
        } elseif ($this->debug) {
            $sqlQueryTime =  microtime(true) - $start;

            if ($this->debug & LMSDB::DEBUG_DETAILS) {
                $this->errors[] = array(
                    'query' => $this->_query,
                    'error' => 'DEBUG: NOERROR',
                    'success' => true,
                    'time' => microtime(true) - $start,
                );
            }

            $this->sqlQueryTime += $sqlQueryTime;
        }

        return $this->_driver_affected_rows();
    }

    public function getSqlQueryTime()
    {
        return $this->sqlQueryTime;
    }

    /**
     * Executes query and returns all rows.
     *
     * @param string $query
     * @param array $inputarray
     * @return array
     */
    public function GetAll($query = null, ?array $inputarray = null)
    {
        if ($query) {
            $this->Execute($query, $inputarray);
        }

        $result = null;

        while ($row = $this->_driver_fetchrow_assoc()) {
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Executes query and returns results as assciative array where key is
     * row value for given key.
     *
     * @param string $query
     * @param string $key
     * @param array $inputarray
     * @return array
     */
    public function GetAllByKey($query = null, $key = null, ?array $inputarray = null)
    {
        if ($query) {
            $this->Execute($query, $inputarray);
        }

        $result = null;

        while ($row = $this->_driver_fetchrow_assoc()) {
            $result[$row[$key]] = $row;
        }

        return $result;
    }

    /**
     * Executes query and return single row.
     *
     * @param string $query
     * @param array $inputarray
     * @return array
     */
    public function GetRow($query = null, ?array $inputarray = null)
    {
        if ($query) {
            $this->Execute($query, $inputarray);
        }

        return $this->_driver_fetchrow_assoc();
    }

    /**
     * Executes query and returns single, first column.
     *
     * @param string $query
     * @param array $inputarray
     * @return array
     */
    public function GetCol($query = null, ?array $inputarray = null)
    {
        if ($query) {
            $this->Execute($query, $inputarray);
        }

        $result = null;

        while ($row = $this->_driver_fetchrow_num()) {
            $result[] = $row[0];
        }

        return $result;
    }

    /**
     * Executes query and returns single value.
     *
     * @param srting $query
     * @param array $inputarray
     * @return string|int|null
     */
    public function GetOne($query = null, ?array $inputarray = null)
    {
        if ($query) {
            $this->Execute($query, $inputarray);
        }

        $result = null;

        $row = $this->_driver_fetchrow_num();

        return is_array($row) ? reset($row) : $row;
    }

    /**
     * Executes query in more optimized way.
     *
     * With Exec() & FetchRow() we can do big results looping in less memory
     * consumptive way than using GetAll() & foreach().
     *
     * @param string $query
     * @param array $inputarray
     * @return null
     */
    public function Exec($query, ?array $inputarray = null)
    {
        if ($this->debug) {
            $start = microtime(true);
        }

        if (!$this->_driver_execute($this->_query_parser($query, $inputarray))) {
            $this->errors[] = array(
                'query' => $this->_query,
                'error' => $this->_driver_geterror()
            );
        } elseif ($this->debug) {
            $sqlQueryTime =  microtime(true) - $start;

            if ($this->debug & LMSDB::DEBUG_DETAILS) {
                $this->errors[] = array(
                    'query' => $this->_query,
                    'error' => 'DEBUG: NOERROR',
                    'success' => true,
                    'time' => $sqlQueryTime,
                );
            }

            $this->sqlQueryTime += $sqlQueryTime;
        }

        if ($this->_driver_num_rows()) {
            return $this->_result;
        } else {
            return null;
        }
    }

    /**
     * Fetches single row from result set. Returns it as associative array.
     *
     * @param type $result
     * @return array
     */
    public function FetchRow($result)
    {
        return $this->_driver_fetchrow_assoc($result);
    }

    /**
     * Creates concat statement for query.
     *
     * @return string
     */
    public function Concat()
    {
        return $this->_driver_concat(func_get_args());
    }

    /**
     * Returns name of sql function used to get time.
     *
     * @return string
     */
    public function Now()
    {
        return $this->_driver_now();
    }

    /**
     * Returns list of tables in database.
     *
     * @return array
     */
    public function ListTables()
    {
        return $this->_driver_listtables();
    }

    /**
     * Begins transaction.
     *
     * @return int|false
     */
    public function BeginTrans()
    {
        if ($this->_upgrade_transaction === true) {
            return true;
        }
        $result = $this->_driver_begintrans();
        if ($result !== false) {
            $this->transactionActive = true;
        }

        return $result;
    }

    public function InTransaction(): bool
    {
        return $this->transactionActive;
    }

    protected function _driver_in_transaction(): bool
    {
        return $this->transactionActive;
    }

    /**
     * Commits transaction.
     *
     * @return int|false
     */
    public function CommitTrans()
    {
        if ($this->_upgrade_transaction === true) {
            return true;
        }

        $result = $this->_driver_committrans();

        if ($result !== false) {
            $this->transactionActive = false;
            $this->releaseHandleLocks(LMSDB::LOCK_TRANSACTION);
            $this->runCommitCallbacks();
        } elseif (!$this->_driver_in_transaction()) {
            $this->transactionActive = false;
            $this->commitCallbacks = [];
            $this->releaseHandleLocks(LMSDB::LOCK_TRANSACTION);
        }

        return $result;
    }

    /**
     * Rollbacks transaction.
     *
     * @return int|false
     */
    public function RollbackTrans()
    {
        if ($this->_upgrade_transaction === true) {
            $this->errors[] = [
                'query' => 'ROLLBACK',
                'error' => 'RollbackTrans() is not allowed during schema upgrade transaction',
            ];
            return false;
        }
        $result = $this->_driver_rollbacktrans();
        if ($result !== false) {
            $this->transactionActive = false;
            $this->commitCallbacks = [];
            $this->releaseHandleLocks(LMSDB::LOCK_TRANSACTION);
        }

        return $result;
    }

    /**
     * Session-scoped named locks can protect resources without database rows.
     * Hold acquired locks until the enclosing transaction ends.
     * PostgreSQL uses the two-integer advisory-lock namespace; MySQL lock names
     * include the database name. Bound waits, including lock-order inversions
     * between batches in an existing transaction.
     */
    protected function lockNamedResource($name): bool
    {
        if ($this->_dbtype == LMSDB::MYSQLI) {
            $name = hash('sha256', $this->_dbname . ':' . $name);

            return (string) $this->GetOne('SELECT GET_LOCK(?, 5)', [$name]) === '1';
        }

        if ($this->_dbtype == LMSDB::POSTGRESQL) {
            $key = $this->namedLockKey($name);
            $deadline = microtime(true) + 5;
            do {
                $locked = $this->GetOne(
                    'SELECT CASE WHEN pg_try_advisory_lock(CAST(? AS integer), CAST(? AS integer)) THEN 1 ELSE 0 END',
                    $key
                );
                if ((string) $locked === '1') {
                    return true;
                }
                if ((string) $locked !== '0') {
                    return false;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
        }

        return false;
    }

    protected function unlockNamedResource($name)
    {
        if ($this->_dbtype == LMSDB::MYSQLI) {
            $name = hash('sha256', $this->_dbname . ':' . $name);
            $this->GetOne('SELECT RELEASE_LOCK(?)', [$name]);
        } elseif ($this->_dbtype == LMSDB::POSTGRESQL) {
            $this->GetOne(
                'SELECT pg_advisory_unlock(CAST(? AS integer), CAST(? AS integer))',
                $this->namedLockKey($name)
            );
        }
    }

    public function AcquireNamedLocks(array $names): bool
    {
        foreach ($names as $name) {
            if (!is_string($name) || $name === '') {
                return false;
            }
        }
        $names = array_unique($names);
        sort($names, SORT_STRING);

        $acquired = [];
        foreach ($names as $name) {
            if (isset($this->namedLocks[$name])) {
                continue;
            }

            if (!$this->lockNamedResource($name)) {
                // In an aborted PostgreSQL transaction, unlock must wait
                // for rollback. Keep track of all acquired session locks.
                if (!$this->transactionActive) {
                    $this->UnLockAllByHandle();
                }
                return false;
            }

            $this->namedLocks[$name] = true;
            $acquired[] = $name;
        }

        return true;
    }

    public function UnLockAllByHandle(): void
    {
        if ($this->transactionActive) {
            return;
        }

        $this->releaseHandleLocks();

        $this->runCommitCallbacks();
    }

    private function releaseHandleLocks(?int $type = null): void
    {
        $types = $type === null ? array_keys($this->locks) : [$type];
        foreach ($types as $lockType) {
            if (empty($this->locks[$lockType])) {
                continue;
            }

            foreach ($this->locks[$lockType] as $lock) {
                $count = $lock['count'];
                while ($count-- > 0 && $this->releaseHandleLock($lock['handle'], $lockType, $lockType === LMSDB::LOCK_TRANSACTION)) {
                }
            }
        }
    }

    /**
     * Run a callback after a successful commit and release of named locks,
     * or immediately if no transaction or named locks are active.
     * Rollback discards pending callbacks. A key replaces a pending callback.
     */
    public function AfterCommit(callable $callback, ?string $key = null)
    {
        if ($key === null) {
            $this->commitCallbacks[] = $callback;
        } else {
            $this->commitCallbacks[$key] = $callback;
        }
        $this->runCommitCallbacks();
    }

    private function runCommitCallbacks()
    {
        if ($this->transactionActive || !empty($this->namedLocks)) {
            return;
        }

        $callbacks = $this->commitCallbacks;
        $this->commitCallbacks = [];
        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    public function DeferCustomerBalanceUpdates(): bool
    {
        return true;
    }

    public function RefreshDeferredCustomerBalances(): bool
    {
        return true;
    }

    /**
     * Locks table.
     *
     * @param string $table
     * @param string $locktype
     * @return int|false
     */
    public function LockTables($table, $locktype = null)
    {
        return $this->_driver_locktables($table, $locktype);
    }

    /**
     * Unlocks table.
     *
     * @return int|false
     */
    public function UnLockTables()
    {
        return $this->_driver_unlocktables();
    }

    /**
     * Returns database engine info.
     *
     * @return string
     */

    private function getHandleLockKey(string|int $handle): string
    {
        return (is_string($handle) ? 's:' : 'i:') . $handle;
    }

    private function acquireHandleLock(string|int $handle, int $type, bool $try = false): bool
    {
        $acquired = $try
            ? $this->_driver_trylockbyhandle($handle, $type)
            : $this->_driver_lockbyhandle($handle, $type);

        if ($acquired) {
            $lockKey = $this->getHandleLockKey($handle);
            if (!isset($this->locks[$type][$lockKey])) {
                $this->locks[$type][$lockKey] = [
                    'handle' => $handle,
                    'count' => 0,
                ];
            }
            $this->locks[$type][$lockKey]['count']++;
        }

        return $acquired;
    }

    public function LockByHandle(string|int $handle, int $type = LMSDB::LOCK_TRANSACTION): bool
    {
        return $this->acquireHandleLock($handle, $type);
    }

    public function tryLockByHandle(string|int $handle, int $type = LMSDB::LOCK_TRANSACTION): bool
    {
        return $this->acquireHandleLock($handle, $type, true);
    }

    public function UnLockByHandle(string|int $handle): bool
    {
        $lockKey = $this->getHandleLockKey($handle);
        if (isset($this->locks[LMSDB::LOCK_TRANSACTION][$lockKey])) {
            $type = LMSDB::LOCK_TRANSACTION;
        } elseif (isset($this->locks[LMSDB::LOCK_SESSION][$lockKey])) {
            $type = LMSDB::LOCK_SESSION;
        } else {
            return false;
        }

        return $this->releaseHandleLock($handle, $type);
    }

    private function releaseHandleLock(string|int $handle, int $type, bool $force = false): bool
    {
        $released = $this->_driver_unlockbyhandle($handle, $type);
        if ($released || $force) {
            $lockKey = $this->getHandleLockKey($handle);
            $this->locks[$type][$lockKey]['count']--;
            if (!$this->locks[$type][$lockKey]['count']) {
                unset($this->locks[$type][$lockKey]);
            }
        }

        return $released || $force;
    }

    public function GetDBVersion()
    {
        return $this->_driver_dbversion();
    }

    /**
     * Sets connection encoding.
     *
     * @param string $name
     * @return bool
     */
    public function SetEncoding($name)
    {
        return $this->_driver_setencoding($name);
    }

    /**
     * Returns id of last inserted element in table.
     *
     * @param string $table
     * @return int
     */
    public function GetLastInsertID($table = null)
    {
        return $this->_driver_lastinsertid($table);
    }

    /**
     * Escapes string for query.
     *
     * @param string $input
     * @return string
     */
    public function Escape($input)
    {
        return $this->_quote_value($input);
    }

    /**
     * Creates group concat string for query.
     *
     * @param string $field
     * @param string $separator
     * @param boolean $distinct
     * @return string
     */
    public function GroupConcat($field, $separator = ',', $distinct = false)
    {
        return $this->_driver_groupconcat($field, $separator, $distinct);
    }

    /**
    * Gets year for date.
    *
    * @param string $date
    * @return year string
    */
    public function Year($date)
    {
        return $this->_driver_year($date);
    }

    /**
    * Gets month for date.
    *
    * @param string $date
    * @return month string
    */
    public function Month($date)
    {
        return $this->_driver_month($date);
    }

    /**
    * Gets day for date.
    *
    * @param string $date
    * @return day string
    */
    public function Day($date)
    {
        return $this->_driver_day($date);
    }

    /**
     * Regular expression match for selected field.
     *
     * @param string $field
     * @param string $regexp
     * @return regexp match string
     */
    public function RegExp($field, $regexp)
    {
        return $this->_driver_regexp($field, $regexp);
    }

    /**
     * Substring match by regular expression for selected field.
     *
     * @param string $field
     * @param string $regexp
     * @return regexp match string
     */
    public function SubstringByRegExp($field, $regexp)
    {
        return $this->_driver_substringbyregexp($field, $regexp);
    }

    /**
     * Regular expression replace for selected field.
     *
     * @param string $field
     * @param string $pattern
     * @param string $replacement
     * @return regexp replace string
     */
    public function RegExpReplace($field, $pattern, $replacement)
    {
        return $this->_driver_regexpreplace($field, $pattern, $replacement);
    }

    /**
     * Convert field variable to specified type.
     *
     * @param string $field
     * @param string $type
     * @return converted field
     */
    public function Cast($field, $type)
    {
        return $this->_driver_cast($field, $type);
    }

    /**
    * Check if database resource exists (table, view)
    *
    * @param string $name
    * @param int $type
    * @return exists boolean
    */
    public function ResourceExists($name, $type)
    {
        return $this->_driver_resourceexists($name, $type);
    }

    public function DisableWarnings()
    {
        $this->_warnings = false;
    }

    public function EnableWarnings()
    {
        $this->_warnings = true;
    }

    /**
     * Prepares query before execution.
     *
     * Replaces metadata and placeholders.
     *
     * @param string $query
     * @param array $inputarray
     * @return string
     */
    protected function _query_parser($query, ?array $inputarray = null)
    {
        // replace metadata
        $query = str_ireplace('?NOW?', $this->_driver_now(), $query);
        $query = str_ireplace('?LIKE?', $this->_driver_like(), $query);

        if ($this->_warnings) {
            $param_count = substr_count($query, '?');
            $array_count = $inputarray ? count($inputarray) : 0;
            if ($param_count != $array_count) {
                $backtrace = Utils::getDebugBacktrace(15);

                if (empty($backtrace)) {
                    $backtraceText = '';
                } else {
                    $backtraceText = 'Stack trace:' . PHP_EOL
                        . implode(
                            PHP_EOL,
                            array_map(
                                function ($item) {
                                    return '  ' . $item;
                                },
                                $backtrace
                            )
                        );
                }

                $logError = "SQL query parser error: parameter count differs from passed argument count ({$param_count} != {$array_count}): "
                    . ($array_count ? var_export($inputarray, true) : '');

                $error = array(
                    'query' => $query,
                    'error' => $logError . PHP_EOL . $backtraceText,
                );
                $this->errors[] = $error;

                writesyslog(
                    $logError
                        . ' (' . str_replace("\t", ' ', $error['query']) . ')' . PHP_EOL
                        . (empty($backtraceText) ? '' : $backtraceText . PHP_EOL),
                    LOG_ERR
                );
            }
        }

        if ($inputarray) {
            foreach ($inputarray as $k => $v) {
                $inputarray[$k] = $this->_quote_value($v);
            }

            // Escape format characters in the query without modifying the parameter values.
            $query = str_replace('%', '%%', $query);
            $query = vsprintf(str_replace('?', '%s', $query), $inputarray);
        }

        return $query;
    }

    /**
     * Quotes value.
     *
     * @param string|null $input
     * @return string
     */
    protected function _quote_value($input)
    {
        // override this method in driver class if it requires other
        // escaping technique

        if ($input === null) {
            return 'NULL';
        } elseif (is_string($input)) {
            return '\'' . addcslashes($input, "'\\\0") . '\'';
        } elseif (is_array($input)) {
            return $this->_quote_array($input);
        } else {
            return $input;
        }
    }

    /**
     * Quotes array.
     *
     * @param array $input
     * @return string
     */
    protected function _quote_array(array $input)
    {
        if (!$input) {
            return 'NULL';
        }

        foreach ($input as $k => $v) {
            $input[$k] = $this->_quote_value($v);
        }

        return '(' . implode(',', $input) . ')';
    }

    /**
     * Returns version.
     *
     * @return string
     */
    public function GetVersion()
    {

        return $this->_version;
    }

    /**
     * Returns revision.
     *
     * @return string
     */
    public function GetRevision()
    {

        return $this->_revision;
    }

    /**
     * Returns driver load state.
     *
     * If driver is loaded returns true otherwise returns false.
     *
     * @return boolean
     */
    public function IsLoaded()
    {

        return $this->_loaded;
    }

    /**
     * Returns database engine type.
     *
     * @return string
     */
    public function GetDbType()
    {

        return $this->_dbtype;
    }

    /**
     * Returns database link.
     *
     * @return resource|boolean|null
     */
    public function GetDbLink()
    {

        return $this->_dblink;
    }

    /**
     * Returns query result.
     *
     * @return resource|null
     */
    public function GetResult()
    {

        return $this->_result;
    }

    /**
     * Returns query diagnostics, including successful queries recorded for debugging.
     *
     * @return array
     */
    public function &GetErrors()
    {

        return $this->errors;
    }

    /**
     * Count actual errors, excluding successful queries recorded for debugging.
     */
    public function GetErrorCount(): int
    {
        $count = 0;
        foreach ($this->errors as $diagnostic) {
            if (empty($diagnostic['success'])) {
                $count++;
            }
        }
        return $count;
    }

    public function GetConnectionError()
    {
        return $this->_connection_error;
    }

    /**
     * Sets errors.
     *
     * @param array $errors
     */
    public function SetErrors(array $errors = array())
    {

        $this->errors = $errors;
    }

    /**
     * Sets debug flag.
     *
     * @param boolean $debug
     */
    public function SetDebug($debug = true)
    {

        $this->debug = $debug;
    }

    public function GetDebug($debug = true)
    {

        return $this->debug;
    }

    /**
     * Logs an upgrade message, also displaying it on the CLI.
     *
     * @param string $message
     */
    private function _upgrade_log($message)
    {
        if (PHP_SAPI === 'cli') {
            echo $message . PHP_EOL;
        }
        writesyslog($message, LOG_INFO);
    }

    private function _upgrade_log_version($pluginclass, $previousVersion, $version)
    {
        $prefix = ($pluginclass === null ? 'CORE ' : 'Plugin ' . $pluginclass . ' ') . 'DB schema version ';
        if ($previousVersion === null) {
            $message = 'installed with value ' . $version;
        } elseif ($previousVersion == $version) {
            $message = "didn't change and has value " . $version;
        } else {
            $message = 'bumped from ' . $previousVersion . ' to ' . $version;
        }

        $this->_upgrade_log($prefix . $message);
    }

    /**
     * Formats a duration in seconds for upgrade logs.
     *
     * @param float $seconds
     * @return string
     */
    private function _upgrade_format_duration($seconds)
    {
        $seconds = max(0, (float) $seconds);
        if ($seconds >= 3600) {
            $hours = (int) floor($seconds / 3600);
            $minutes = (int) floor(fmod($seconds, 3600) / 60);
            $rest = fmod($seconds, 60);
            return sprintf('%d h %d min %.3f s', $hours, $minutes, $rest);
        }
        if ($seconds >= 60) {
            $minutes = (int) floor($seconds / 60);
            $rest = fmod($seconds, 60);
            return sprintf('%d min %.3f s', $minutes, $rest);
        }
        return sprintf('%.3f s', $seconds);
    }

    /**
     * A migration opts out of the runner transaction with its own line:
     * // LMS-UPGRADE-TRANSACTION: off
     *
     * @param string $fname
     * @return bool
     */
    private function _upgrade_transaction_disabled($fname)
    {
        $source = file_get_contents($fname);
        return is_string($source)
            && preg_match('/^\s*\/\/\s*LMS-UPGRADE-TRANSACTION:\s*off\s*$/m', $source) === 1;
    }

    private function _upgrade_drop_idle_transaction_errors($errorsCount)
    {
        while (count($this->errors) > $errorsCount) {
            $error = $this->errors[count($this->errors) - 1]['error'] ?? null;
            if (empty($error) || !is_string($error)) {
                break;
            }
            $message = strtolower($error);
            if (!str_contains($message, 'no transaction in progress')
                && !str_contains($message, 'no active transaction')
                && !str_contains($message, 'there is no current transaction')) {
                break;
            }
            array_pop($this->errors);
        }
    }

    /**
     * Rolls back the transaction opened by UpgradeDb().
     */
    private function _upgrade_rollback()
    {
        $useTransaction = $this->_upgrade_transaction === true;
        $this->_upgrade_transaction = null;
        if ($useTransaction) {
            $errorsCount = count($this->errors);
            $this->RollbackTrans();
            $this->_upgrade_drop_idle_transaction_errors($errorsCount);
        }
    }

    public function UpgradeDb($dbver = DBVERSION, $pluginclass = null, $libdir = null, $docdir = null)
    {
        $keytype = 'dbversion' . (is_null($pluginclass) ? '' : '_' . $pluginclass);
        $warnings = $this->_warnings;
        $this->DisableWarnings();
        try {
            // Avoid serializing ordinary requests when the schema is already current.
            $errors = $this->errors;
            $version = $this->GetOne('SELECT keyvalue FROM dbinfo WHERE keytype = ?', [$keytype]);
            if ($version !== null && $version !== false && $version >= $dbver) {
                if (PHP_SAPI === 'cli') {
                    $this->_upgrade_log_version($pluginclass, $version, $version);
                }
                return $dbver;
            }

            // A concurrent installer may create dbinfo before the locked read.
            $this->errors = $errors;

            // The lock must survive commits between migration files.
            $postgres = $this->_dbtype == LMSDB::POSTGRESQL;
            $handle = 'lms.upgrade.' . md5($this->_dbname);
            $locked = $this->LockByHandle($handle, LMSDB::LOCK_SESSION);
            if (!$locked) {
                throw new RuntimeException('Could not acquire database upgrade lock');
            }

            try {
                return $this->_upgrade_schema($keytype, $dbver, $pluginclass, $libdir, $docdir);
            } finally {
                $this->UnLockByHandle($handle);
            }
        } finally {
            $this->_warnings = $warnings;
        }
    }

    private function _upgrade_schema($keytype, $dbver, $pluginclass, $libdir, $docdir)
    {
        // Another session may have upgraded the schema while we waited.
        $dbversion = $this->GetOne('SELECT keyvalue FROM dbinfo WHERE keytype = ?', [$keytype]);
        $lastupgrade = null;
        if ($dbversion !== null && $dbversion !== false) {
            if ($dbver > $dbversion) {
                if (isset($GLOBALS['CONFIG']['database']['auto_update']) && ConfigHelper::checkValue($GLOBALS['CONFIG']['database']['auto_update'])) {
                    $old_locale = setlocale(LC_NUMERIC, '0');
                    setlocale(LC_NUMERIC, 'C');

                    set_time_limit(0);

                    if ($this->_dbtype == LMSDB::POSTGRESQL && $this->GetOne('SELECT COUNT(*) FROM information_schema.routines
                        WHERE routine_name = ? AND specific_schema = ?', array('array_agg', 'pg_catalog')) > 1) {
                        $this->Execute('DROP AGGREGATE IF EXISTS array_agg(anyelement)');
                    }

                    $lastupgrade = $dbversion;

                    if (is_null($libdir)) {
                        $libdir = LIB_DIR;
                    }

                    $filename_prefix = $this->_dbtype == LMSDB::POSTGRESQL ? 'postgres' : 'mysql';

                    $pendingupgrades = array();
                    $upgradelist = getdir(
                        $libdir . DIRECTORY_SEPARATOR . 'upgradedb',
                        '^' . $filename_prefix . '\.[0-9]{10}\.php$'
                    );
                    if (!empty($upgradelist)) {
                        foreach ($upgradelist as $upgrade) {
                            $upgradeversion = preg_replace(
                                '/^' . $filename_prefix . '\.([0-9]{10})\.php$/',
                                '\1',
                                $upgrade
                            );

                            if ($upgradeversion > $dbversion && $upgradeversion <= $dbver) {
                                $pendingupgrades[] = $upgradeversion;
                            }
                        }
                    }

                    if (empty($pendingupgrades)) {
                        $this->_upgrade_log('No pending upgrades');
                    } else {
                        sort($pendingupgrades);
                        $coreDbVersion = null;
                        if ($pluginclass !== null) {
                            $coreDbVersion = $this->GetOne(
                                'SELECT keyvalue FROM dbinfo WHERE keytype = ?',
                                ['dbversion']
                            );
                        }
                        $schemaUpgradeStartedAt = microtime(true);
                        $this->_upgrade_log(
                            'Schema upgrade (' . $keytype . ') started at ' . date('Y-m-d H:i:s')
                        );
                        try {
                            foreach ($pendingupgrades as $upgrade) {
                                $fname = $libdir . DIRECTORY_SEPARATOR . 'upgradedb'
                                    . DIRECTORY_SEPARATOR . $filename_prefix . '.' . $upgrade . '.php';
                                $useTransaction = !$this->_upgrade_transaction_disabled($fname);
                                $committed = false;
                                $fileStartedAt = microtime(true);
                                try {
                                    if ($useTransaction) {
                                        $started = $this->BeginTrans();
                                        $this->_upgrade_transaction = true;
                                        if ($started === false || $this->errors) {
                                            $this->_upgrade_log('Error in DB schema upgrade: ' . $fname);
                                            $this->_upgrade_rollback();
                                            break;
                                        }
                                    }
                                    require $fname;
                                    if ($this->errors) {
                                        $this->_upgrade_log('Error in DB schema upgrade: ' . $fname);
                                        $this->_upgrade_rollback();
                                        break;
                                    }
                                    if ($pluginclass !== null
                                        && $coreDbVersion !== null
                                        && $coreDbVersion !== false
                                        && $coreDbVersion !== ''
                                    ) {
                                        $this->Execute(
                                            'UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?',
                                            [$coreDbVersion, 'dbversion']
                                        );
                                    }
                                    $this->Execute(
                                        'UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?',
                                        [$upgrade, $keytype]
                                    );
                                    if ($this->errors) {
                                        $this->_upgrade_log('Error in DB schema upgrade: ' . $fname);
                                        $this->_upgrade_rollback();
                                        break;
                                    }
                                    $this->_upgrade_transaction = null;
                                    if ($useTransaction) {
                                        $errorsCount = count($this->errors);
                                        $result = $this->CommitTrans();
                                        $this->_upgrade_drop_idle_transaction_errors($errorsCount);
                                        if ($result === false || count($this->errors) > $errorsCount) {
                                            $this->RollbackTrans();
                                            $this->_upgrade_drop_idle_transaction_errors($errorsCount);
                                            $this->_upgrade_log('Error in DB schema upgrade: ' . $fname);
                                            break;
                                        }
                                    }
                                    $committed = true;
                                    $this->_upgrade_log(
                                        'DB version is now: ' . $upgrade
                                        . ', took ' . $this->_upgrade_format_duration(microtime(true) - $fileStartedAt)
                                    );
                                    $lastupgrade = $upgrade;
                                } catch (Throwable $e) {
                                    if ($useTransaction && !$committed) {
                                        $this->_upgrade_transaction = true;
                                        $this->_upgrade_rollback();
                                    }
                                    $this->errors[] = [
                                        'query' => $fname,
                                        'error' => $e->getMessage(),
                                    ];
                                    $this->_upgrade_log('Error in DB schema upgrade: ' . $fname);
                                    break;
                                } finally {
                                    $this->_upgrade_transaction = null;
                                }
                            }
                        } finally {
                            $this->_upgrade_log(
                                'Schema upgrade (' . $keytype . ') took '
                                . $this->_upgrade_format_duration(microtime(true) - $schemaUpgradeStartedAt)
                            );
                        }
                    }

                    setlocale(LC_NUMERIC, $old_locale);
                } else {
                    $lastupgrade = $dbversion;

                    if (empty($pluginclass)) {
                        $error_message = 'CORE';
                    } else {
                        $error_message = "Plugin '" . $pluginclass . "'";
                    }
                    $this->_upgrade_errors[] = $error_message . " database schema could be updated"
                        . " from version '" . $dbversion . "' to '" . $dbver . "'<br>";
                }
            }
            if (empty($this->errors)) {
                $this->_upgrade_log_version($pluginclass, $dbversion, $lastupgrade ?? $dbversion);
            }
        } else {
            // save current errors
            $err_tmp = $this->errors;
            $this->errors = array();

            if (is_null($pluginclass)) {
                // check if dbinfo table exists (call by name)
                $dbinfo = $this->GetOne('SELECT COUNT(*) FROM information_schema.tables WHERE table_name = ?', array('dbinfo'));
                // check if any tables exists in this database
                $tables = $this->GetOne('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema NOT IN (?, ?)', array('information_schema', 'pg_catalog'));
            } else {
                $dbinfo = $this->GetOne('SELECT keyvalue FROM dbinfo WHERE keytype = ?', array('dbinfo_' . $pluginclass));
                $tables = 0;
            }
            // if there are no tables we can install lms database
            if (empty($dbinfo) && $tables == 0 && empty($this->errors)) {
                // detect database type and select schema dump file to load
                if ($this->_dbtype == LMSDB::POSTGRESQL) {
                    $schema = 'lms.pgsql';
                } elseif ($this->_dbtype == LMSDB::MYSQL || $this->_dbtype == LMSDB::MYSQLI) {
                    $schema = 'lms.mysql';
                } else {
                    throw new RuntimeException('Could not determine database type!');
                }

                if (is_null($docdir)) {
                    $docdir = SYS_DIR . DIRECTORY_SEPARATOR . 'doc';
                }

                if (!$sql = file_get_contents($docdir . DIRECTORY_SEPARATOR . $schema)) {
                    throw new RuntimeException('Could not open database schema file ' . $docdir . DIRECTORY_SEPARATOR . $schema);
                }

                if ($this->MultiExecute($sql) === false) {    // execute
                    throw new RuntimeException('Could not load database schema!');
                }
                $version = $this->GetOne('SELECT keyvalue FROM dbinfo WHERE keytype = ?', [$keytype]);
                if ($version !== null && $version !== false && empty($this->errors)) {
                    $this->_upgrade_log_version($pluginclass, null, $version);
                }
            } else {                 // database might be installed so don't miss any error
                $this->errors = array_merge($err_tmp, $this->errors);
            }
        }

        return $lastupgrade ?? $dbver;
    }

    public function getUpgradeErrors()
    {
        return $this->_upgrade_errors;
    }
}
