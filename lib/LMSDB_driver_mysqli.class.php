<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSDB_driver_mysqli
 *
 * MySQLi engine driver wrapper for LMS.
 *
 * @package LMS
 */
class LMSDB_driver_mysqli extends LMSDB_common implements LMSDBDriverInterface
{
    private $multiExecuteError = null;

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

        if (!extension_loaded('mysqli')) {
            trigger_error('MySQLi extension not loaded!', E_USER_WARNING);
            $this->_loaded = false;
            return;
        }

        mysqli_report(MYSQLI_REPORT_OFF);

        $this->_dbtype = LMSDB::MYSQLI;

        //$this->_version .= ' ('.preg_replace('/^.Revision: ([0-9.]+).*/','\1',$this->_revision).'/'.preg_replace('/^.Revision: ([0-9.]+).*/','\1','$Revision$').'-mysqli)';
        $this->_version .= '';
        if ($this->Connect($dbhost, $dbuser, $dbpasswd, $dbname)) {
            $this->Execute('SET SESSION sql_mode = \'\'');
            $this->Execute('SET @lms_current_user = ?', array('0'));
        }
    }

    /**
     * Returns database engine info.
     *
     * @return string
     */
    public function _driver_dbversion()
    {
        return @mysqli_get_server_info($this->_dblink);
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
        $this->_dblink = @mysqli_connect($dbhost, $dbuser, $dbpasswd, $dbname);
        if ($this->_dblink) {
            $this->_dbhost = $dbhost;
            $this->_dbuser = $dbuser;
            $this->_dbname = $dbname;
            $this->_loaded = true;
        } else {
            $this->_error = true;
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
     * Returns errors.
     *
     * @return string
     */
    public function _driver_geterror()
    {
        if ($this->multiExecuteError !== null) {
            return $this->multiExecuteError;
        }
        if ($this->_dblink) {
            return mysqli_error($this->_dblink);
        } elseif ($this->_query) {
            return 'We\'re not connected!';
        } else {
            return mysqli_connect_error();
        }
    }

    /**
     * Disconnects driver from database.
     *
     * @return bool
     */
    public function _driver_disconnect()
    {
        $this->_loaded = false;
        if (empty($this->_dblink)) {
            return true;
        }

        $link = $this->_dblink;
        $this->_dblink = null;
        return @mysqli_close($link);
    }

    /**
     * Selects database.
     *
     * @param string $dbname
     * @return bool
     */
    public function _driver_selectdb($dbname)
    {
        $result = mysqli_select_db($this->_dblink, $dbname);
        if ($result) {
            $this->_dbname = $dbname;
        }
        return $result;
    }

    /**
     * Executes query.
     *
     * @param string $query
     * @return resource
     */
    public function _driver_execute($query)
    {
        $this->multiExecuteError = null;
        $this->_query = $query;

        $this->_result = @mysqli_query($this->_dblink, $query);
        if ($this->_result) {
            $this->_error = false;
        } else {
            $this->_error = true;
        }
        return $this->_result;
    }

    /**
     * Split a MySQL script without treating delimiters inside literals or comments as SQL boundaries.
     */
    private function splitQueries(string $query): ?array
    {
        $queries = [];
        $delimiter = ';';
        $length = strlen($query);
        $start = 0;
        $hasSql = false;

        for ($i = 0; $i < $length;) {
            // DELIMITER is a client directive, only recognized at the start of a line outside SQL.
            if ($i === 0 || $query[$i - 1] === "\n") {
                $directive = $i + strspn($query, " \t", $i);
                if ($directive + 9 <= $length
                    && substr_compare($query, 'DELIMITER', $directive, 9, true) === 0
                    && str_contains(" \t\r\n", $query[$directive + 9] ?? '')) {
                    $end = strpos($query, "\n", $directive);
                    $end = $end === false ? $length : $end;
                    $delimiter = trim(substr($query, $directive + 9, $end - $directive - 9));
                    if ($hasSql || $delimiter === '' || strpbrk($delimiter, " \t\r\n\\") !== false) {
                        return null;
                    }
                    $start = $i = $end + 1;
                    continue;
                }
            }

            $char = $query[$i];
            $next = $query[$i + 1] ?? '';
            if ($char === $delimiter[0] && substr_compare($query, $delimiter, $i, strlen($delimiter)) === 0) {
                if ($hasSql) {
                    $queries[] = substr($query, $start, $i - $start);
                }
                $i += strlen($delimiter);
                $start = $i;
                $hasSql = false;
                continue;
            }

            if ($char === '#' || ($char === '-' && $next === '-' && isset($query[$i + 2])
                && ord($query[$i + 2]) <= 32)) {
                $end = strpos($query, "\n", $i);
                $i = $end === false ? $length : $end + 1;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $end = strpos($query, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                // Version-specific MySQL and MariaDB comments can themselves contain executable SQL.
                $hasSql = $hasSql || substr_compare($query, '/*!', $i, 3) === 0
                    || substr_compare($query, '/*M!', $i, 4) === 0;
                $i = $end + 2;
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $hasSql = true;
                while (++$i < $length) {
                    if ($query[$i] === '\\' && $char !== '`') {
                        ++$i;
                    } elseif ($query[$i] === $char) {
                        if (($query[$i + 1] ?? '') !== $char) {
                            break;
                        }
                        ++$i;
                    }
                }
                if ($i >= $length) {
                    return null;
                }
            } elseif (!str_contains(" \t\r\n\v\f", $char)) {
                $hasSql = true;
            }
            ++$i;
        }

        if ($hasSql) {
            $queries[] = substr($query, $start);
        }
        return $queries;
    }

    /**
     * Executes multiple queries at once.
     *
     * @param string $query
     * @return boolean
     */
    public function _driver_multi_execute($query)
    {
        $this->multiExecuteError = null;
        $this->_query = $query;

        $queries = $this->splitQueries($query);
        if ($queries === null) {
            $this->multiExecuteError = 'Invalid MySQL script: incomplete literal, comment or DELIMITER directive';
            $this->_result = false;
            $this->_error = true;
            return false;
        }
        foreach ($queries as $q) {
            $this->_driver_execute($q);
            if ($this->_error) {
                return false;
            }
        }

        $this->_error = false;
        return true;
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
            return mysqli_fetch_array($result ?: $this->_result, MYSQLI_ASSOC);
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
            return mysqli_fetch_array($this->_result, MYSQLI_NUM);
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
            return mysqli_affected_rows($this->_dblink);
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
            return mysqli_num_rows($this->_result);
        } else {
            return false;
        }
    }

    /**
     * Returns name of sql function used to get time.
     *
     * @return string
     */
    public function _driver_now()
    {
        return 'UNIX_TIMESTAMP64()';
    }

    /**
     * Returns name of sql function used for "like" statement.
     *
     * @return string
     */
    public function _driver_like()
    {
        return 'LIKE';
    }

    /**
     * Returns concat sql part.
     *
     * @param string $input
     * @return string
     */
    public function _driver_concat($input)
    {
        $return = implode(', ', $input);
        return 'CONCAT(' . $return . ')';
    }

    /**
     * Returns list of tables in database.
     *
     * @return array
     */
    public function _driver_listtables()
    {
        return $this->GetCol('SELECT table_name FROM information_schema.tables 
				WHERE table_type = ? AND table_schema = ?', array('BASE TABLE', $this->_dbname));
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

    /**
     * Locks table.
     *
     * @param string $table
     * @param string $locktype
     */
    public function _driver_locktables($table, $locktype = null)
    {
        $locktype = $locktype ? strtoupper($locktype) : 'WRITE';

        if (is_array($table)) {
            $this->Execute('LOCK TABLES ' . implode(' ' . $locktype . ', ', $table) . ' ' . $locktype);
        } else {
            $this->Execute('LOCK TABLES ' . $table . ' ' . $locktype);
        }
    }

    private function getLockKey(string $name): string
    {
        return hash('sha256', $this->_dbname . ':' . $name);
    }

    private function lockByHandleHelper(string|int $handle, int $type, bool $try = false): bool
    {
        $lockHandle = is_string($handle) ? $this->getLockKey($handle) : (string) $handle;

        $acquiredLock = (string) $this->GetOne(
            'SELECT GET_LOCK(?, ?)',
            [
                $lockHandle,
                $try ? 0 : 2147483647,
            ]
        ) === '1';

        if ($acquiredLock) {
            if (!isset($this->locks[$type][$handle])) {
                $this->locks[$type][$handle] = [
                    'handle' => $lockHandle,
                    'count' => 0,
                ];
            }
            $this->locks[$type][$handle]['count']++;
        }

        return $acquiredLock;
    }

    public function _driver_lockbyhandle(string|int $handle, int $type = LMSDB::LOCK_TRANSACTION): bool
    {
        return $this->lockByHandleHelper($handle, $type);
    }

    public function _driver_trylockbyhandle(string|int $handle, int $type = LMSDB::LOCK_TRANSACTION): bool
    {
        return $this->lockByHandleHelper($handle, $type, true);
    }

    public function _driver_unlockbyhandle(string|int $handle): bool
    {
        if (isset($this->locks[LMSDB::LOCK_TRANSACTION][$handle])) {
            $type = LMSDB::LOCK_TRANSACTION;
        } elseif (isset($this->locks[LMSDB::LOCK_SESSION][$handle])) {
            $type = LMSDB::LOCK_SESSION;
        } else {
            throw new RuntimeException('Unable to release lock which is not acquired earlier.');
        }

        $lockHandle = $this->locks[$type][$handle]['handle'];
        $this->locks[$type][$handle]['count']--;
        if (!$this->locks[$type][$handle]['count']) {
            unset($this->locks[$type][$handle]);
        }

        return (string) $this->GetOne('SELECT RELEASE_LOCK(?)', [$lockHandle]) === '1';
    }

    /**
     * Unlocks tables.
     */
    public function _driver_unlocktables()
    {
        $this->Execute('UNLOCK TABLES');
    }

    /**
     * Returns last inserted element id.
     *
     * @param string $table
     * @return int
     */
    public function _driver_lastinsertid($table = null)
    {
        return $this->GetOne('SELECT LAST_INSERT_ID()');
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
            return 'GROUP_CONCAT(' . $field . ' SEPARATOR ' . $separator . ')';
        } else {
            return 'GROUP_CONCAT(DISTINCT ' . $field . ' SEPARATOR ' . $separator . ')';
        }
    }

    /**
     * Sets connection encoding.
     *
     * @param string $name Connection name
     */
    public function _driver_setencoding($name)
    {
        return mysqli_set_charset($this->_dblink, $name);
    }

    protected function _quote_value($input)
    {
        if (is_string($input)) {
            return "'" . mysqli_real_escape_string($this->_dblink, $input) . "'";
        }

        return parent::_quote_value($input);
    }

    /**
    * Gets year for date.
    *
    * @param string $date
    * @return year string
    */
    public function _driver_year($date)
    {
        return 'YEAR(' . $date . ')';
    }

    /**
    * Gets month for date.
    *
    * @param string $date
    * @return month string
    */
    public function _driver_month($date)
    {
        return 'MONTH(' . $date . ')';
    }

    /**
    * Gets day for date.
    *
    * @param string $date
    * @return day string
    */
    public function _driver_day($date)
    {
        return 'DAY(' . $date . ')';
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
        return $field . ' REGEXP ' . $this->_quote_value((string) $regexp);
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
        return 'REGEXP_SUBSTR(' . $field . ', ' . $this->_quote_value((string) $regexp) . ')';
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
        return 'REGEXP_REPLACE(' . $field . ', ' . $this->_quote_value((string) $pattern)
            . ', ' . $this->_quote_value((string) $replacement) . ')';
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
        return 'CAST(' . $field . ' AS ' . $type . ')';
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
                    $type = 'BASE TABLE';
                } else {
                    $type = 'VIEW';
                }
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.tables
					WHERE table_schema = ? AND table_name = ? AND table_type = ?',
                    array($this->_dbname, $name, $type)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_COLUMN:
                [$table_name, $column_name] = explode('.', $name);
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.columns
					WHERE table_schema = ? AND table_name = ? AND column_name = ?',
                    array($this->_dbname, $table_name, $column_name)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_CONSTRAINT:
                if (strpos($name, '.') !== false) {
                    [$table_name, $constraint_name] = explode('.', $name);
                    return $this->GetOne(
                        'SELECT COUNT(*) FROM information_schema.table_constraints
						WHERE table_schema = ? AND table_name = ? AND constraint_name = ?',
                        array($this->_dbname, $table_name, $constraint_name)
                    ) > 0;
                } else {
                    return $this->GetOne(
                        'SELECT COUNT(*) FROM information_schema.table_constraints
						WHERE table_schema = ? AND constraint_name = ?',
                        array($this->_dbname, $name)
                    ) > 0;
                }
                break;
            case LMSDB::RESOURCE_TYPE_INDEX:
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.statistics
                    WHERE table_schema = ? AND index_name = ?',
                    array($this->_dbname, $name)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_COLUMN_TYPE:
                [$table_name, $column_name, $column_type] = explode('.', $name);
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.columns
                    WHERE table_schema = ? AND table_name = ? AND column_name = ? AND column_type = ?',
                    array($this->_dbname, $table_name, $column_name, $column_type)
                ) > 0;
                break;
            case LMSDB::RESOURCE_TYPE_TRIGGER:
                return $this->GetOne(
                    'SELECT COUNT(*) FROM information_schema.triggers
                    WHERE trigger_schema = ? AND trigger_name = ?',
                    array($this->_dbname, $name)
                ) > 0;
                break;
        }
    }
}
