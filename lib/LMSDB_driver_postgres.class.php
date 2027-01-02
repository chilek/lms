<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSDB_driver_postgres
 *
 * PostgreSQL engine driver wrapper for LMS.
 *
 * @package LMS
 */
class LMSDB_driver_postgres extends LMSDB_common implements LMSDBDriverInterface
{

    /**
     * Constructs driver.
     *
     * Connects to database.
     *
     * @param string $dbhost
     * @param string $dbuser
     * @param string $dbpasswd
     * @param string $dbname
     * @return void
     */
    public function __construct($dbhost, $dbuser, $dbpasswd, $dbname)
    {
        parent::__construct();

        if (!extension_loaded('pgsql')) {
            trigger_error('PostgreSQL extension not loaded!', E_USER_WARNING);
            $this->_loaded = false;
            return;
        }

        $this->_dbtype = LMSDB::POSTGRESQL;

        //$this->_version .= ' ('.preg_replace('/^.Revision: ([0-9.]+).*/','\1',$this->_revision).'/'.preg_replace('/^.Revision: ([0-9.]+).*/','\1','$Revision$').')';
        $this->_version .= '';
        if ($this->Connect($dbhost, $dbuser, $dbpasswd, $dbname)) {
            $this->Execute('SELECT set_config(\'lms.current_user\', ?, false)', array('0'));
        }
    }

    /**
     * Returns database engine info.
     *
     * @return string
     */
    public function _driver_dbversion()
    {
        return $this->GetOne("SELECT split_part(version(),' ',2)");
    }

    /**
     * Connects to database.
     *
     * @param string $dbhost
     * @param string $dbuser
     * @param string $dbpasswd
     * @param string $dbname
     * @return void
     */
    public function _driver_connect($dbhost, $dbuser, $dbpasswd, $dbname)
    {
        if (strpos($dbhost, ':') !== false) {
            [$host, $port] = explode(':', $dbhost);
        } else {
            $host = $dbhost;
            $port = '';
        }

        $cstring = implode(' ', array(
            ($host != '' ? 'host=' . $host : ''),
            ($port != '' ? 'port=' . $port : ''),
            ($dbuser != '' ? 'user=\'' . addcslashes($dbuser, '\'\\') . '\'' : ''),
            ($dbpasswd != '' ? 'password=\'' . addcslashes($dbpasswd, '\'\\') . '\'' : ''),
            ($dbname != '' ? 'dbname=\'' . addcslashes($dbname, '\'\\') . '\'' : ''),
            'connect_timeout=10'
        ));

        $this->_dblink = @pg_connect($cstring, PGSQL_CONNECT_FORCE_NEW);
        if ($this->_dblink) {
            $this->_dbhost = $dbhost;
            $this->_dbuser = $dbuser;
            $this->_dbname = $dbname;
            $this->_error = false;
            $this->_loaded = true;
        } else {
            $this->_error = true;
            $this->_connection_error ??= 'PostgreSQL connection failed';
        }

        return $this->_dblink;
    }

    /**
     * Closes driver.
     */
    public function _driver_shutdown()
    {
        $this->_driver_disconnect();
    }

    /**
     * Disconnects driver from database.
     *
     * @return bool
     */
    public function _driver_disconnect()
    {
        $this->_loaded = false;
        if (!empty($this->_dblink)) {
            @pg_close($this->_dblink);
            $this->_dblink = null;
        }
    }

    /**
     * Selects database.
     *
     * @param string $dbname
     * @throws Exception
     */
    public function _driver_selectdb($dbname)
    {
        throw new Exception('PostgreSQL driver cannot change dbname. Sorry...');
    }

    /**
     * Returns errors.
     *
     * @return string
     */
    public function _driver_geterror()
    {
        if ($this->_dblink) {
            return pg_last_error($this->_dblink);
        } else {
            return $this->_connection_error;
            //return 'We\'re not connected!';
        }
    }

    /**
     * Executes query.
     *
     * @param string $query
     * @return resource
     */
    public function _driver_execute($query)
    {
        $this->_query = $query;
        $this->_result = @pg_query($this->_dblink, $query);
        if ($this->_result) {
            $this->_error = false;
        } else {
            $this->_error = true;
        }
        return $this->_result;
    }

    /**
     * Executes multiple queries at once.
     *
     * @param string $query
     * @return boolean
     */
    public function _driver_multi_execute($query)
    {
        return $this->_driver_execute($query);
    }

    /**
     * Returns single row from resource as associative array.
     *
     * @param resource $result
     * @return array|boolean
     */
    public function _driver_fetchrow_assoc($result = null)
    {
        if (!$this->_error) {
            return @pg_fetch_array($result ?: $this->_result, null, PGSQL_ASSOC);
        } else {
            return false;
        }
    }

    /**
     * Returns single row from resource as array.
     *
     * @return array|boolean
     */
    public function _driver_fetchrow_num()
    {
        if (!$this->_error) {
            return @pg_fetch_array($this->_result, null, PGSQL_NUM);
        } else {
            return false;
        }
    }

    /**
     * Returns number of affected rows or false on query failure.
     *
     * @return int|boolean
     */
    public function _driver_affected_rows()
    {
        if (!$this->_error) {
            return @pg_affected_rows($this->_result);
        } else {
            return false;
        }
    }

    /**
     * Returns number of rows in result reqource or false on failure.
     *
     * @return int|boolean
     */
    public function _driver_num_rows()
    {
        if (!$this->_error) {
            return @pg_num_rows($this->_result);
        } else {
            return false;
        }
    }

    public function _quote_value($input)
    {
        if (!is_string($input)) {
            return parent::_quote_value($input);
        }

        $literal = @pg_escape_literal($this->_dblink, $input);
        if ($literal === false) {
            throw new RuntimeException('Unable to quote PostgreSQL text value.');
        }

        // libpq may put a space before the E prefix of an escape string.
        $literal = ltrim($literal);
        if (!str_contains($input, '?')) {
            return $literal;
        }

        // Keep literal question marks out of the LMS placeholder parser.
        return ($literal[0] === 'E' ? '' : 'E') . str_replace('?', '\u003f', $literal);
    }

    /**
     * Returns name of sql function used to get time.
     *
     * @return string
     */
    public function _driver_now()
    {
        return 'EXTRACT(EPOCH FROM CURRENT_TIMESTAMP(0))::bigint';
    }

    /**
     * Returns name of sql function used for "like" statement.
     *
     * @return string
     */
    public function _driver_like()
    {
        return 'ILIKE';
    }

    /**
     * Returns concat sql part.
     *
     * @param string $input
     * @return string
     */
    public function _driver_concat($input)
    {
        return implode(' || ', $input);
    }

    /**
     * Returns list of tables in database.
     *
     * @return array
     */
    public function _driver_listtables()
    {
        return $this->GetCol('SELECT relname AS name FROM pg_class WHERE relkind = \'r\' and relname !~ \'^pg_\' and relname !~ \'^sql_\'');
    }

    public function DeferCustomerBalanceUpdates(): bool
    {
        return $this->Execute("SELECT set_config('lms.customer_balance_updates', 'deferred', true)") !== false;
    }

    public function RefreshDeferredCustomerBalances(): bool
    {
        $state = $this->GetOne("SELECT current_setting('lms.customer_balance_updates', true)");
        if ($state !== 'dirty') {
            return $state === 'deferred';
        }

        // Do not wait for a competing writer while holding billing's own write locks.
        if ($this->Execute('LOCK TABLE cash, receiptcontents, cashregs IN SHARE MODE NOWAIT') === false) {
            return false;
        }

        return $this->Execute('SELECT customerbalances_refresh()') !== false;
    }

    /**
     * Begins transaction.
     *
     * @return int|false
     */
    public function _driver_begintrans()
    {
        return $this->Execute('BEGIN');
    }

    /**
     * Commits transaction.
     *
     * @return int|false
     */
    public function _driver_committrans()
    {
        if ($this->_dblink && pg_transaction_status($this->_dblink) === PGSQL_TRANSACTION_INERROR) {
            $this->Execute('ROLLBACK');
            return false;
        }

        return $this->Execute('COMMIT');
    }

    /**
     * Rollbacks transactions.
     *
     * @return int|false
     */
    public function _driver_rollbacktrans()
    {
        return $this->Execute('ROLLBACK');
    }

    private function _driver_locktables_filter_helper($table)
    {
        return !$this->_driver_resourceexists($table, LMSDB::RESOURCE_TYPE_VIEW);
    }

    /**
     * Locks table.
     *
     * @param string $table
     * @param string $locktype
     * @todo: locktype
     */
    public function _driver_locktables($table, $locktype = null)
    {
        if (is_array($table)) {
            $table = array_filter($table, array($this, '_driver_locktables_filter_helper'));
            $this->Execute('LOCK ' . implode(', ', $table));
        } else {
            $this->Execute('LOCK ' . $table);
        }
    }

    /**
     * Unlocks tables.
     *
     * @return boolean
     */
    public function _driver_unlocktables()
    {
        return true;
    }

    private function getLockKey(string $name): array
    {
        $digest = md5($name);
        $key = [];
        foreach ([0, 8] as $offset) {
            $value = hexdec(substr($digest, $offset, 8));
            $key[] = $value > 2147483647 ? $value - 4294967296 : $value;
        }

        return $key;
    }

    private function lockByHandleHelper(string|int $handle, int $type, bool $try = false): bool
    {
        $lockHandle = is_string($handle) ? $this->getLockKey($handle) : $handle;

        if (is_array($lockHandle)) {
            $lockAcquired = $this->GetOne(
                $try
                    ? 'SELECT pg_try_advisory' . ($type === LMSDB::LOCK_SESSION ? '' : '_xact') . '_lock(?, ?)::int'
                    : 'SELECT CASE WHEN pg_advisory' . ($type === LMSDB::LOCK_SESSION ? '' : '_xact') . '_lock(?, ?) IS NOT NULL THEN 1 ELSE 0 END',
                $lockHandle
            ) === '1';
        } else {
            $lockAcquired = $this->GetOne(
                $try
                    ? 'SELECT pg_try_advisory' . ($type === LMSDB::LOCK_SESSION ? '' : '_xact') . '_lock(?)::int'
                    : 'SELECT CASE WHEN pg_advisory' . ($type === LMSDB::LOCK_SESSION ? '' : '_xact') . '_lock(?) IS NOT NULL THEN 1 ELSE 0 END',
                [
                    $lockHandle,
                ]
            ) === '1';
        }

        if ($lockAcquired) {
            if (!isset($this->locks[$type][$handle])) {
                $this->locks[$type][$handle] = [
                    'handle' => $lockHandle,
                    'count' => 0,
                ];
            }
            $this->locks[$type][$handle]['count']++;
        }

        return $lockAcquired;
    }

    public function _driver_lockbyhandle(string|int $handle, int $type = LMSDB::LOCK_TRANSACTION): bool
    {
        return $this->lockByHandleHelper($handle, $type);
    }

    public function _driver_trylockbyhandle(string|int $handle, int $type = LMSDB::LOCK_TRANSACTION): bool
    {
        return $this->lockByHandleHelper($handle, $type, true);
    }

    public function _driver_unlockbyhandle(string|int $handle, ?int $type = null): bool
    {
        if ($type === null) {
            $type = isset($this->locks[LMSDB::LOCK_TRANSACTION][$handle])
                ? LMSDB::LOCK_TRANSACTION
                : LMSDB::LOCK_SESSION;
        }

        if (!isset($this->locks[$type][$handle])) {
            throw new RuntimeException('Unable to release lock which is not acquired earlier.');
        }

        $lockHandle = $this->locks[$type][$handle]['handle'];
        $this->locks[$type][$handle]['count']--;
        if (empty($this->locks[$type][$handle]['count'])) {
            unset($this->locks[$type][$handle]);
        }

        return $type === LMSDB::LOCK_SESSION
            ? $this->GetOne(
                'SELECT pg_advisory_unlock(?' . (is_array($lockHandle) ? ' ,?' : '') . ')::int',
                is_array($lockHandle) ? $lockHandle : [$lockHandle]
            ) === '1'
            : true;
    }

    /**
     * Returns last inserted element id.
     *
     * @param string $table
     * @return int
     */
    public function _driver_lastinsertid($table = null)
    {
        if ($table === null) {
            return $this->GetOne('SELECT lastval()');
        } else {
            return $this->GetOne('SELECT currval(?)', array($table . '_id_seq'));
        }
    }

    /**
     * Creates group concat sql part.
     *
     * @param string $field
     * @param string $separator
     * @param boolean $distinct
     * @return string
     */
    public function _driver_groupconcat($field, $separator = ',', $distinct = false)
    {
        $separator = $this->_quote_value((string) $separator);
        if ($distinct === false) {
            return 'array_to_string(array_agg(' . $field . '), ' . $separator . ')';
        } else {
            return 'array_to_string(array_agg(DISTINCT ' . $field . '), ' . $separator . ')';
        }
    }

    /**
     * Sets connection encoding.
     *
     * @param string $name Client encoding
     * @return bool
     */
    public function _driver_setencoding($name)
    {
        return pg_set_client_encoding($this->_dblink, $name) === 0;
    }

    /**
    * Gets year for date.
    *
    * @param string $date
    * @return year string
    */
    public function _driver_year($date)
    {
        return 'DATE_PART(\'year\', ' . $date . '::timestamp)';
    }

    /**
    * Gets month for date.
    *
    * @param string $date
    * @return month string
    */
    public function _driver_month($date)
    {
        return 'DATE_PART(\'month\', ' . $date . '::timestamp)';
    }

    /**
    * Gets day for date.
    *
    * @param string $date
    * @return day string
    */
    public function _driver_day($date)
    {
        return 'DATE_PART(\'day\', ' . $date . '::timestamp)';
    }

    /**
     * Regular expression match for selected field.
     *
     * @param string $field
     * @param string $regexp
     * @return regexp match string
     */
    public function _driver_regexp($field, $regexp)
    {
        return $field . ' ~ ' . $this->_quote_value($regexp);
    }

    /**
     * Substring match by regular expression for selected field.
     *
     * @param string $field
     * @param string $regexp
     * @return regexp match string
     */
    public function _driver_substringbyregexp($field, $regexp)
    {
        return 'SUBSTRING(' . $field . ' FROM ' . $this->_quote_value($regexp) . ')';
    }

    /**
     * Regular expression replace for selected field.
     *
     * @param string $field
     * @param string $pattern
     * @param string $replacement
     * @return regexp replace string
     */
    public function _driver_regexpreplace($field, $pattern, $replacement)
    {
        return 'regexp_replace(' . $field . ', ' . $this->_quote_value($pattern) . ', ' . $this->_quote_value($replacement) . ', \'g\')';
    }

    /**
     * Convert field variable to specified type.
     *
     * @param string $field
     * @param string $type
     * @return converted field
     */
    public function _driver_cast($field, $type)
    {
        return $field . '::' . $type;
    }

    /**
    * Check if database resource exists (table, view)
    *
    * @param string $name
    * @param int $type
    * @return exists boolean
    */
    public function _driver_resourceexists($name, $type)
    {
        switch ($type) {
            case LMSDB::RESOURCE_TYPE_TABLE:
            case LMSDB::RESOURCE_TYPE_VIEW:
                if ($type == LMSDB::RESOURCE_TYPE_TABLE) {
                    $table_type = 'BASE TABLE';
                } else {
                    $table_type = 'VIEW';
                }
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.tables
					WHERE table_catalog=? AND table_name=? AND table_type=? AND table_schema = current_schema()',
                    array($this->_dbname, $name, $table_type)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_COLUMN:
                [$table_name, $column_name] = explode('.', $name);
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.columns
					WHERE table_catalog = ? AND table_name = ? AND column_name = ? AND table_schema = current_schema()',
                    array($this->_dbname, $table_name, $column_name)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_CONSTRAINT:
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.table_constraints
					WHERE table_catalog = ? AND constraint_name = ? AND constraint_schema = current_schema()',
                    array($this->_dbname, $name)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_INDEX:
                return $this->GetOne(
                    'SELECT COUNT(*) FROM pg_indexes WHERE indexname = ? AND schemaname = current_schema()',
                    array($name)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_COLUMN_TYPE:
                [$table_name, $column_name, $column_type] = explode('.', $name);
                if (preg_match('/^(?<type>[^\(]+)(?:\((?<length>[0-9]+(?:\s*,\s*[0-9]+)?)\))?$/', $column_type, $m)) {
                    $column_type = $m['type'];
                    $column_length = $m['length'] ?? null;
                }
                if (isset($column_length)) {
                    if ($column_type == 'varchar') {
                        return $this->GetOne(
                            'SELECT COUNT(*) FROM information_schema.columns
                            WHERE table_catalog = ?
                                AND table_schema = current_schema()
                                AND table_name = ?
                                AND column_name = ?
                                AND udt_name = ?
                                AND character_maximum_length = ?',
                            array($this->_dbname, $table_name, $column_name, $column_type, $column_length)
                        ) > 0;
                    } elseif ($column_type == 'numeric' && preg_match('/^(?<precision>[0-9]+)\s*,\s*(?<scale>[0-9]+)$/', $column_length, $m)) {
                        return $this->GetOne(
                            'SELECT COUNT(*) FROM information_schema.columns
                            WHERE table_catalog = ?
                                AND table_schema = current_schema()
                                AND table_name = ?
                                AND column_name = ?
                                AND udt_name = ?
                                AND numeric_precision = ?
                                AND numeric_scale = ?',
                            array($this->_dbname, $table_name, $column_name, $column_type, $m['precision'], $m['scale'])
                        ) > 0;
                    }
                } else {
                    return $this->GetOne(
                        'SELECT COUNT(*) FROM information_schema.columns
                        WHERE table_catalog = ? AND table_schema = current_schema()
                            AND table_name = ? AND column_name = ? AND udt_name = ?',
                        array($this->_dbname, $table_name, $column_name, $column_type)
                    ) > 0;
                }
                break;
            case LMSDB::RESOURCE_TYPE_TRIGGER:
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.triggers
                    WHERE trigger_catalog = ?
                        AND trigger_name = ? AND trigger_schema = current_schema()',
                    array($this->_dbname, $name)
                ) > 0;
                break;
        }
    }
}
