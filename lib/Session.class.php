<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class Session
{
    public $SID = null;         // session unique ID
    public $_version = '1.11-git';      // library version
    public $_revision = '$Revision$';   // library revision
    private $_content = array();        // session content array
    private $_tab_content = array();    // web browser tab session content array
    private $_persistent_settings = array();    // user persistent settings
    public $_updated = false;           // indicates that content has
                        // been altered
    public $DB = null;              // database library object
    public $timeout = 600;          // timeout since session will
                        // be destroyed
    private $expired = false;
    private $timeToExpire = 0;
    private $settings_timeout = 28800;          // timeout since user settings will
                        // be cleared
    public $autoupdate = false;     // do automatic update on each
                        // save() or save_by_ref() ?
    public $GCprob = 10;            // probality (in percent) of
                        // garbage collector procedure

    private $tabId = null;

    public const HISTORY_SIZE = 10;

    private static $oldHistoryEntry = '';
    private static $historyEntry = '';

    public function __construct(&$DB, $timeout = 0, $settings_timeout = 0)
    {
        $this->DB =& $DB;

        if (isset($timeout) && $timeout != 0) {
            $this->timeout = $timeout;
        }

        if (isset($settings_timeout)) {
            $this->settings_timeout = $settings_timeout;
        }

        if (!isset($_COOKIE['SID'])) {
            $this->_createSession();
        } else {
            $this->_restoreSession();
        }

        if (random_int(1, 100) <= $this->GCprob) {
            $this->_garbageCollector();
        }

        $formTabId = $_GET['form_tab_id'] ?? null;
        if (self::isValidTabId($formTabId)) {
            $this->tabId = $formTabId;
        } elseif (isset($_COOKIE['tabId'])) {
            $this->tabId = $_COOKIE['tabId'];
        }
    }

    public function isExpired()
    {
        return $this->expired;
    }

    public function getTimeToExpire()
    {
        return $this->timeToExpire;
    }

    public function close()
    {
        $this->_saveSession();
        $this->SID = null;
        $this->_content = array();
        $this->_tab_content = array();
    }

    public function finish()
    {
        $this->_destroySession();
    }

    public function makeSID()
    {
        return bin2hex(random_bytes(32));
    }

    private static function decodeContent($content): ?array
    {
        if (!is_string($content) || $content === '') {
            return null;
        }

        $decoded = @unserialize($content, array('allowed_classes' => false));
        return is_array($decoded) ? $decoded : null;
    }

    private static function isAuthenticatedContent(array $content): bool
    {
        $id = $content['session_id'] ?? null;
        $login = $content['session_login'] ?? null;

        return is_string($login) && $login !== ''
            && (is_int($id) || is_string($id))
            && filter_var($id, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) !== false;
    }

    public function hasAuthenticatedUser(): bool
    {
        return self::isAuthenticatedContent($this->_content);
    }

    public function restore_user_settings($force_settings_restore = false)
    {
        if ($this->hasAuthenticatedUser()) {
            $settings = $this->DB->GetRow('SELECT settings, persistentsettings FROM users WHERE login = ?', array($this->_content['session_login']));
        } else {
            $settings = null;
        }
        if (!empty($settings)) {
            if (isset($settings['persistentsettings'])) {
                $this->_persistent_settings = self::decodeContent($settings['persistentsettings']) ?? array();
            }
            $settings = self::decodeContent($settings['settings']);
            // Persisted user preferences must not overwrite authentication state.
            if ($settings !== null) {
                foreach (array_keys($settings) as $key) {
                    if (is_string($key) && str_starts_with($key, 'session_')) {
                        unset($settings[$key]);
                    }
                }
            }
            if (!empty($settings) && (!isset($settings['mtime'])
                || time() - $settings['mtime'] < $this->settings_timeout || $force_settings_restore)) {
                $this->_content = array_merge($this->_content, $settings);
                if (isset($this->_content['tabs'])) {
                    $this->_tab_content = $this->_content['tabs'];
                    unset($this->_content['tabs']);
                }
            }
        }
    }

    // new browser tab can be opened as hidden or tabid of new tab can be not initialised
    // so we have to be careful and handle 'backto' session variable in special way and
    // correct this variable when new tab id has been determined before the moment
    public static function getOldHistoryEntry()
    {
        return self::$oldHistoryEntry;
    }

    public static function getHistoryEntry()
    {
        return self::$historyEntry;
    }

    private function isValidHistoryEntry(mixed $entry): bool
    {
        return is_string($entry)
            && $entry !== ''
            && strlen($entry) <= 8192
            && preg_match('~\A(?:[a-zA-Z0-9._!$&\'()*+,;=:@/?\~\[\]-]|%[0-9a-fA-F]{2})*\z~', $entry) === 1;
    }

    private static function isValidTabId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[0-9]{1,32}$/D', $id) === 1;
    }

    // True means the request was recognized as a tab-history request, not that it wrote to the session.
    public function historyQuirks(array $params): bool
    {
        if (!self::isValidTabId($params['old_tab_id'] ?? null)
            || !self::isValidTabId($params['tab_id'] ?? null)) {
            return false;
        }

        if (!$this->hasAuthenticatedUser()
            || !$this->isValidHistoryEntry($params['old_history_entry'] ?? null)
            || !$this->isValidHistoryEntry($params['history_entry'] ?? null)) {
            return true;
        }

        $this->DB->BeginTrans();
        $this->DB->LockTables('sessions');

        $content = $this->DB->GetOne('SELECT content FROM sessions WHERE id = ?', array($this->SID));
        $content = self::decodeContent($content);

        if ($content === null || !self::isAuthenticatedContent($content)
            || empty($content['session_logname']) || !is_string($content['session_logname'])) {
            $this->DB->UnLockTables();
            $this->DB->RollbackTrans();

            return true;
        }

        if (!isset($content['tabs'][$params['tab_id']])) {
            $content['tabs'][$params['tab_id']] = array();
        }

        if (isset($content['tabs'][$params['old_tab_id']]['history'])) {
            $old_history_entry = array_pop($content['tabs'][$params['old_tab_id']]['history']);
            if ($old_history_entry != $params['old_history_entry']) {
                array_push($content['tabs'][$params['old_tab_id']]['history'], $params['old_history_entry']);
            } else {
                array_push($content['tabs'][$params['old_tab_id']]['history'], $old_history_entry);
            }
        }
        if (!isset($content['tabs'][$params['tab_id']]['history'])) {
            $content['tabs'][$params['tab_id']]['history'] = array();
        }
        array_pop($content['tabs'][$params['tab_id']]['history']);
        array_push($content['tabs'][$params['tab_id']]['history'], $params['history_entry']);

        $this->DB->Execute('UPDATE sessions SET content = ? WHERE id = ?', array(serialize($content), $this->SID));

        $this->DB->UnLockTables();
        $this->DB->CommitTrans();

        return true;
    }

    public function getPostToken()
    {
        return $this->SID ? hash_hmac('sha256', 'lms-csrf', $this->SID) : null;
    }

    public function validatePostToken()
    {
        $token = $this->getPostToken();
        return ($_SERVER['REQUEST_METHOD'] ?? null) === 'POST' && is_string($token) && is_string($_POST['csrf_token'] ?? null)
            && hash_equals($token, $_POST['csrf_token']);
    }

    public function save($variable, $content, $tab = false)
    {
        if ($variable == 'backto') {
            $this->add_history_entry(preg_replace('/^\?/', '', $content));
            return;
        }
        if ($tab) {
            if (!isset($this->_tab_content[$this->tabId])) {
                $this->_tab_content[$this->tabId] = array();
            }
            $this->_tab_content[$this->tabId][$variable] = $content;
        } else {
            $this->_content[$variable] = $content;
        }

        if ($variable == 'session_login') {
            $this->restore_user_settings();
        }

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function save_by_ref($variable, &$content, $tab = false)
    {
        if ($tab) {
            if (!isset($this->_tab_content[$this->tabId])) {
                $this->_tab_content[$this->tabId] = array();
            }
            $this->_tab_content[$this->tabId][$variable] =& $content;
        } else {
            $this->_content[$variable] =& $content;
        }
        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function restore($variable, &$content, $tab = false)
    {
        if ($tab) {
            $content = $this->_tab_content[$this->tabId][$variable] ?? null;
        } else {
            $content = $this->_content[$variable] ?? null;
        }
    }

    public function get($variable, $tab = false)
    {
        if ($variable == 'backto') {
            return $this->get_history_entry();
        }
        if ($tab) {
            return $this->_tab_content[$this->tabId][$variable] ?? null;
        } else {
            return $this->_content[$variable] ?? null;
        }
    }

    public function remove($variable, $tab = false)
    {
        if ($variable == 'backto') {
            return $this->remove_history_entry();
        }
        if ($tab) {
            if (isset($this->_tab_content[$this->tabId][$variable])) {
                unset($this->_tab_content[$this->tabId][$variable]);
            } else {
                return false;
            }
        } else {
            if (isset($this->_content[$variable])) {
                unset($this->_content[$variable]);
            } else {
                return false;
            }
        }
        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
        return true;
    }

    public function is_set($variable, $tab = false)
    {
        if ($variable == 'backto') {
            $entry = $this->get_history_entry();
            return !empty($entry);
        }
        if ($tab) {
            return isset($this->_tab_content[$this->tabId][$variable]);
        } else {
            return isset($this->_content[$variable]);
        }
    }

    public function add_history_entry($entry = null)
    {
        if (!isset($entry)) {
            $entry = $_SERVER['QUERY_STRING'];
        }
        if (!isset($this->_tab_content[$this->tabId]['history'])) {
            $this->_tab_content[$this->tabId]['history'] = array();
        }
        self::$oldHistoryEntry = end($this->_tab_content[$this->tabId]['history']);
        self::$historyEntry = $entry;
        if (!isset($this->_tab_content[$this->tabId])) {
            $this->_tab_content[$this->tabId] = array();
        }
        $last_entry = end($this->_tab_content[$this->tabId]['history']);
        if (empty($last_entry) || $last_entry != $entry) {
            array_push($this->_tab_content[$this->tabId]['history'], $entry);
        }
        $this->_tab_content[$this->tabId]['history'] =
            array_slice($this->_tab_content[$this->tabId]['history'], self::HISTORY_SIZE * -1);

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function redirect_to_history_entry($default = null)
    {
        if (isset($this->_tab_content[$this->tabId]['history'])) {
            $url = $this->remove_history_entry();
            $this->close();
            header('Location: ?' . $url);
            die;
        } elseif (isset($default)) {
            $this->close();
            header('Location: ?' . $default);
            die;
        }
    }

    public function remove_history_entry()
    {
        if (isset($this->_tab_content[$this->tabId]['history'])) {
            $entry = array_pop($this->_tab_content[$this->tabId]['history']);
            if ($this->autoupdate) {
                $this->_saveSession();
            } else {
                $this->_updated = true;
            }
            return $entry;
        } else {
            return null;
        }
    }

    public function get_history_entry($default = null)
    {
        if (isset($this->_tab_content[$this->tabId]['history'])) {
            return end($this->_tab_content[$this->tabId]['history']);
        } else {
            return $default;
        }
    }

    public function _createSession()
    {
        $this->SID = $this->makeSID();
        $this->_content = array();
        $this->_tab_content = array();
        $this->_content['tabs'] = $this->_tab_content;
        $this->DB->Execute(
            'INSERT INTO sessions (id, ctime, mtime, atime, vdata, content) VALUES (?, ?NOW?, ?NOW?, ?NOW?, ?, ?)',
            array($this->SID, serialize($this->makeVData()), serialize($this->_content))
        );
        $this->_setSIDCookie();
    }

    private function _setSIDCookie()
    {
        setcookie('SID', $this->SID, array(
            'httponly' => true,
            'secure' => Utils::isSecureConnection(),
            'samesite' => 'Lax',
        ));
    }

    // regenerate the session identifier while keeping session content,
    // to prevent session fixation across a privilege change (e.g. login)
    public function regenerateSID()
    {
        $oldSID = $this->SID;
        $this->SID = $this->makeSID();
        $this->DB->Execute(
            'UPDATE sessions SET id = ? WHERE id = ?',
            array($this->SID, $oldSID)
        );
        $this->_setSIDCookie();
    }

    public function _restoreSession()
    {
        $this->SID = $_COOKIE['SID'];

        $row = $this->DB->GetRow('SELECT *, ?NOW? AS tt FROM sessions WHERE id = ?', array($this->SID));

        if ($row && serialize($this->makeVData()) == $row['vdata']) {
            $content = self::decodeContent($row['content']);
            if ($content === null) {
                $this->_destroySession();
                $this->_createSession();
                return;
            }

            // login timeout specific for current user (hacky code but should work)
            if (self::isAuthenticatedContent($content)) {
                $user_timeout = $this->DB->GetOne(
                    'SELECT value FROM uiconfig WHERE section = ? AND var = ? AND userid = ?',
                    array(
                        'phpui',
                        'timeout',
                        $content['session_id'],
                    )
                );
            }
            if (!empty($user_timeout)) {
                $this->timeout = $user_timeout;
            }

            if (($row['mtime'] < $row['tt'] - $this->timeout) && ($row['atime'] < $row['tt'] - $this->timeout)) {
                $this->expired = true;
                $this->_destroySession();
            } else {
                // Expiration uses a strict comparison, so the boundary second is still valid.
                $this->timeToExpire = max(1, max($row['mtime'], $row['atime']) + $this->timeout - $row['tt']);
                if (!isset($_POST['xjxfun']) && !isset($_GET['ajax'])) {
                    $this->DB->Execute('UPDATE sessions SET atime = ?NOW? WHERE id = ?', array($this->SID));
                }
                $this->_content = $content;
                $this->restore_user_settings(true);
                return;
            }
        } elseif ($row) {
            $this->_destroySession();
        }

        $this->_createSession();
    }

    public function _saveSession()
    {
        static $session_variables = array('session_id' => true, 'session_login' => true,
            'session_target_login' => true, 'session_logname' => true, 'session_logrname' => true,
            'session_last' => true,
            'session_lastip' => true,
            'session_smsauthenticated' => true,
            'session_smspassword' => true,
            'session_retries' => true,
            'backto' => true,
            'history' => true, 'lastmodule' => true, 'session_passwdrequiredchange' => true,
            'session_authcoderequired' => true, 'session_twofactorauthrequiredchange' => true,
            'session_twofactorauthrequirechange' => true,
            'session_passverified' => true, 'tabs' => true, 'prepared_persistent_filters' => true,
            'session_browser_fingerprint' => true);

        if ($this->autoupdate || $this->_updated) {
            $content = array_merge($this->_content, array('tabs' => $this->_tab_content));
            $session_content = array_intersect_key($content, $session_variables);
            $settings_content = array_diff_key($content, $session_variables);
            $settings_content['mtime'] = time();

            // new browser tab can be opened as hidden or tabid of new tab can be not initialised
            // so we have to be careful and handle 'backto' session variable in special way and
            // we should check if tabs info in session content stored in database didn't change
            // in mean time and if it did than one or more from ajax calls changed it and we should
            // use it as reliable source of info.

            $this->DB->BeginTrans();
            $this->DB->LockTables('sessions');

            $sid = $this->DB->GetOne('SELECT content FROM sessions WHERE id = ?', array($this->SID));
            if (!empty($sid)) {
                $content = self::decodeContent($sid) ?? array();
            }
            if (isset($content['tabs']) && is_array($content['tabs'])
                && (!is_array($session_content['tabs']) || count($content['tabs']) > count($session_content['tabs']))) {
                $session_content['tabs'] = $content['tabs'];
            }

            $this->DB->Execute(
                'UPDATE sessions SET content = ?, mtime = ?NOW? WHERE id = ?',
                array(serialize($session_content), $this->SID)
            );

            $this->DB->UnLockTables();
            $this->DB->CommitTrans();

            if (isset($this->_content['session_login'])) {
                $this->DB->Execute(
                    'UPDATE users SET settings = ?, persistentsettings = ? WHERE login = ?',
                    array(serialize($settings_content), serialize($this->_persistent_settings), $this->_content['session_login'])
                );
            }
        }
    }

    public function removeUserSessions($userId, $keepCurrent = false)
    {
        $userId = intval($userId);
        if ($userId <= 0) {
            return;
        }

        $sessions = $this->DB->GetAll('SELECT id, content FROM sessions');
        if (empty($sessions)) {
            return;
        }

        $ids = [];
        foreach ($sessions as $session) {
            if ($keepCurrent && $session['id'] === $this->SID) {
                continue;
            }
            $content = self::decodeContent($session['content']);
            if ($content && isset($content['session_id']) && intval($content['session_id']) === $userId) {
                $ids[] = $session['id'];
            }
        }

        if ($ids) {
            $this->DB->Execute('DELETE FROM sessions WHERE id IN ?', [$ids]);
        }
    }

    public function _destroySession()
    {
        if (isset($this->_content['mtime']) && time() - $this->_content['mtime'] >= $this->settings_timeout) {
            if (isset($this->_content['session_login'])) {
                $this->DB->Execute('UPDATE users SET settings = ? WHERE login = ?', array('', $this->_content['session_login']));
            }
        }
        $this->DB->Execute('DELETE FROM sessions WHERE id = ?', array($this->SID));
        $this->_content = array();
        $this->_tab_content = array();
        $this->SID = null;
    }

    public function get_persistent_setting($variable)
    {
        return $this->_persistent_settings[$variable] ?? null;
    }

    public function save_persistent_setting($variable, $content)
    {
        $this->_persistent_settings[$variable] = $content;

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function saveFilter($filter, $module = null, $persistentKeys = null, $reversePersistentKeys = false, $id = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        if (isset($id)) {
            if (!isset($this->_content['filters'][$module]['subfilters'][$id])) {
                $this->_content['filters'][$module]['subfilters'][$id] = array();
            } elseif (isset($this->_content['filters'][$module]['subfilters'][$id]['persistent_filter']) && !isset($filter['persistent_filter'])) {
                $filter['persistent_filter'] = $this->_content['filters'][$module]['subfilters'][$id]['persistent_filter'];
            }
            $this->_content['filters'][$module]['subfilters'][$id] = $filter;
            if (isset($persistentKeys)) {
                $this->_content['prepared_persistent_filters'][$module]['subfilters'][$id] = Utils::filterArrayByKeys(
                    $filter,
                    $persistentKeys,
                    $reversePersistentKeys
                );
            } elseif (isset($this->_content['prepared_persistent_filters'][$module]['subfilters'][$id])) {
                unset($this->_content['prepared_persistent_filters'][$module]['subfilters'][$id]);
            }
        } else {
            $this->_content['filters'][$module] = $filter;
            if (isset($persistentKeys)) {
                $this->_content['prepared_persistent_filters'][$module] = Utils::filterArrayByKeys(
                    $filter,
                    $persistentKeys,
                    $reversePersistentKeys
                );
            } elseif (isset($this->_content['prepared_persistent_filters'][$module])) {
                unset($this->_content['prepared_persistent_filters'][$module]);
            }
        }

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function getFilter($module = null, $id = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        if (isset($id)) {
            if (isset($this->_content['prepared_persistent_filters'][$module]['subfilters'][$id])) {
                $filter = $this->_content['prepared_persistent_filters'][$module]['subfilters'][$id];
                unset($this->_content['prepared_persistent_filters'][$module]['subfilters'][$id]);
                return $filter;
            } else {
                return $this->_content['filters'][$module]['subfilters'][$id];
            }
        } elseif (isset($this->_content['filters'][$module]['subfilters'])) {
            if (isset($this->_content['prepared_persistent_filters'][$module]['subfilters'])) {
                $filter = $this->_content['prepared_persistent_filters'][$module]['subfilters'];
                unset($this->_content['prepared_persistent_filters'][$module]['subfilters']);
                return $filter;
            } else {
                return $this->_content['filters'][$module]['subfilters'];
            }
        } elseif (!isset($this->_content['filters'][$module])) {
            return array();
        }

        if (isset($this->_content['prepared_persistent_filters'][$module])) {
            $filter = $this->_content['prepared_persistent_filters'][$module];
            unset($this->_content['prepared_persistent_filters'][$module]);
            return $filter;
        } else {
            return $this->_content['filters'][$module];
        }
    }

    public function removeFilter($module = null, $id = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        if (isset($id)) {
            if (isset($this->_content['filters'][$module]['subfilters'][$id])) {
                unset($this->_content['filters'][$module]['subfilters'][$id]);
                if ($this->autoupdate) {
                    $this->_saveSession();
                } else {
                    $this->_updated = true;
                }
                return true;
            } else {
                return false;
            }
        } else {
            if (isset($this->_content['filters'][$module])) {
                unset($this->_content['filters'][$module]);
                if ($this->autoupdate) {
                    $this->_saveSession();
                } else {
                    $this->_updated = true;
                }
                return true;
            } else {
                return false;
            }
        }
    }

    public function savePersistentFilter($name, $filter, $module = null, $id = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        if (isset($id)) {
            $this->_persistent_settings['filters'][$module]['subfilters'][$id][$name] = $filter;
        } else {
            $this->_persistent_settings['filters'][$module][$name] = $filter;
        }

        if ($this->autoupdate) {
            $this->_saveSession();
        } else {
            $this->_updated = true;
        }
    }

    public function getPersistentFilter($name, $module = null, $id = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        if (isset($id)) {
            return $this->_persistent_settings['filters'][$module]['subfilters'][$id][$name] ?? array();
        } elseif (!isset($this->_persistent_settings['filters'][$module][$name])) {
            return array();
        }

        return $this->_persistent_settings['filters'][$module][$name];
    }

    public function getAllPersistentFilters($module = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        $result = array();

        if (isset($this->_persistent_settings['filters'][$module]['subfilters'])) {
            foreach ($this->_persistent_settings['filters'][$module]['subfilters'] as $filter_id => $filters) {
                if (!isset($result[$filter_id])) {
                    $result[$filter_id] = array();
                }
                foreach ($filters as $filter_name => $filter) {
                    $result[$filter_id][] = array(
                        'text' => $filter_name,
                        'value' => $filter_name,
                    );
                }
            }
            return $result;
        } elseif (!isset($this->_persistent_settings['filters'][$module])) {
            return array();
        }

        foreach ($this->_persistent_settings['filters'][$module] as $filter_name => $filter) {
            $result[] = array(
                'text' => $filter_name,
                'value' => $filter_name,
            );
        }

        return $result;
    }

    public function removePersistentFilter($name, $module = null, $id = null)
    {
        if (empty($module)) {
            $module = $this->_content['module'];
        }

        if (isset($id)) {
            if (isset($this->_persistent_settings['filters'][$module]['subfilters'][$id][$name])) {
                unset($this->_persistent_settings['filters'][$module]['subfilters'][$id][$name]);
                if ($this->autoupdate) {
                    $this->_saveSession();
                } else {
                    $this->_updated = true;
                }
                return true;
            } else {
                return false;
            }
        } elseif (isset($this->_persistent_settings['filters'][$module][$name])) {
            unset($this->_persistent_settings['filters'][$module][$name]);
            if ($this->autoupdate) {
                $this->_saveSession();
            } else {
                $this->_updated = true;
            }
            return true;
        } else {
            return false;
        }
    }

    public function _garbageCollector()
    {
        // deleting sessions with timeout exceeded
        $this->DB->Execute('DELETE FROM sessions WHERE atime < ?NOW? - ? AND mtime < ?NOW? - ?', array($this->timeout, $this->timeout));
        return true;
    }

    public function makeVData()
    {
        foreach (array('REMOTE_ADDR', 'REMOTE_HOST', 'HTTP_USER_AGENT', 'HTTP_VIA', 'HTTP_X_FORWARDED_FOR', 'SERVER_NAME', 'SERVER_PORT') as $vkey) {
            if (isset($_SERVER[$vkey])) {
                $vdata[$vkey] = $_SERVER[$vkey];
            }
        }
        return $vdata ?? null;
    }

    public function redirect($location)
    {
        $this->close();
        header('Location: ' . $location);
        die;
    }

    public function clearLoginTimeout()
    {
        $this->DB->Execute('UPDATE sessions SET atime = ?NOW? WHERE id = ?', array($this->SID));
    }
}
