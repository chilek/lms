<?php

class UserpanelPinRecoveryKeys
{
    public const DEFAULT_KEY_PATH = '/etc/lms/ebok.key';
    public const MAX_LINK_VALIDITY = 3600;

    public static function isHttps(): bool
    {
        return in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true);
    }

    private static function readFileKey(string $path): ?string
    {
        if ($path === '' || $path[0] !== '/' || strlen($path) > 4095 || preg_match('/[[:cntrl:]]/', $path)) {
            return null;
        }
        // Never allow an application or web-root asset to serve as a secret.
        $file = @realpath($path);
        if ($file === false || !@is_file($file)) {
            return null;
        }
        foreach ([defined('SYS_DIR') ? SYS_DIR : dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? ''] as $directory) {
            $directory = $directory !== '' ? @realpath($directory) : false;
            if ($directory !== false && str_starts_with($file, rtrim($directory, '/') . '/')) {
                return null;
            }
        }
        $permissions = @fileperms($file);
        if ($permissions === false || ($permissions & 0037) !== 0) {
            return null;
        }
        $contents = @file_get_contents($file, false, null, 0, 129);
        if ($contents === false || strlen($contents) > 128) {
            return null;
        }
        $encoded = trim($contents);
        $key = base64_decode($encoded, true);
        return is_string($key) && strlen($key) === 32 && base64_encode($key) === $encoded ? $key : null;
    }

    public static function path(LMSDBInterface $db, int $divisionId): ?string
    {
        $path = $db->GetOne('SELECT userpanel_pin_key_path FROM divisions WHERE id = ?', [$divisionId]);
        return is_string($path) && $path !== '' ? $path : null;
    }

    public static function any(LMSDBInterface $db): bool
    {
        $paths = $db->GetCol('SELECT userpanel_pin_key_path FROM divisions WHERE userpanel_pin_key_path IS NOT NULL') ?: [];
        foreach ($paths as $path) {
            if (self::readFileKey($path) !== null) {
                return true;
            }
        }
        return false;
    }

    public static function read(LMSDBInterface $db, int $divisionId, bool $forUpdate = false): ?array
    {
        if ($divisionId < 1) {
            return null;
        }
        $path = $db->GetOne(
            'SELECT userpanel_pin_key_path FROM divisions WHERE id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$divisionId]
        );
        $fileKey = is_string($path) ? self::readFileKey($path) : null;
        if ($fileKey === null) {
            return null;
        }
        // The division and configured path are part of the key scope.
        $key = hash_hmac('sha256', "lms-userpanel-division-key-v2\0" . $divisionId . "\0" . $path, $fileKey, true);
        $fingerprint = substr(hash_hmac('sha256', 'lms-userpanel-key-fingerprint', $key), 0, 32);
        return ['key' => $key, 'fingerprint' => $fingerprint];
    }

    public static function replace(
        LMSDBInterface $db,
        int $divisionId,
        $input,
        callable $saveDivision
    ): string {
        if ($divisionId < 1) {
            return 'unavailable';
        }
        if (!is_string($input)) {
            return 'invalid';
        }
        $path = trim($input);
        $path = $path === '' ? self::DEFAULT_KEY_PATH : $path;
        if (self::readFileKey($path) === null) {
            return 'invalid';
        }
        if ($db->BeginTrans() === false) {
            return 'unavailable';
        }
        $committed = false;
        try {
            $errorCount = count($db->GetErrors());
            $division = $db->GetRow(
                'SELECT userpanel_pin_key_path FROM divisions WHERE id = ? FOR UPDATE',
                [$divisionId]
            );
            if (!$division || LMSDB::hasQueryErrors($db, $errorCount)) {
                return 'unavailable';
            }
            $samePath = $division['userpanel_pin_key_path'] === $path;
            if (!$samePath && (
                $db->Execute('UPDATE divisions SET userpanel_pin_key_path = ? WHERE id = ?', [$path, $divisionId]) !== 1
                || $db->Execute(
                    'UPDATE up_pin_apps SET enabled = 0, nonce = ?
                    WHERE customerid IN (SELECT id FROM customers WHERE divisionid = ?)',
                    [bin2hex(random_bytes(32)), $divisionId]
                ) === false
            )) {
                return 'unavailable';
            }

            $saveDivision();
            if (LMSDB::hasQueryErrors($db, $errorCount) || $db->CommitTrans() === false) {
                return 'unavailable';
            }
            $committed = true;
            return $samePath ? 'unchanged' : 'saved';
        } catch (mysqli_sql_exception $e) {
            return 'unavailable';
        } finally {
            if (!$committed) {
                $db->RollbackTrans();
            }
        }
    }
}
