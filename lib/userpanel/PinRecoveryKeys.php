<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace Lms\Userpanel;

class PinRecoveryKeys
{
    public const MAX_LINK_VALIDITY = 3600;

    private static function configuredKey()
    {
        global $CONFIG;

        // The raw INI configuration is not merged with database overrides.
        return $CONFIG['userpanel']['pin_recovery_key'] ?? null;
    }

    public static function isConfigured(): bool
    {
        $key = self::configuredKey();
        return $key !== null && $key !== '';
    }

    private static function masterKey(): ?string
    {
        $encoded = self::configuredKey();
        if (!is_string($encoded)) {
            return null;
        }
        $key = base64_decode($encoded, true);
        return is_string($key) && strlen($key) === 32 && base64_encode($key) === $encoded ? $key : null;
    }

    public static function available(): bool
    {
        return self::masterKey() !== null;
    }

    public static function read(int $divisionId): ?array
    {
        $masterKey = self::masterKey();
        if ($divisionId < 0 || $masterKey === null) {
            return null;
        }

        // Derive independent division keys from the instance key, including the default division scope (0).
        $key = hash_hmac('sha256', "lms-userpanel-division-key-v3\0" . $divisionId, $masterKey, true);
        $fingerprint = substr(hash_hmac('sha256', 'lms-userpanel-key-fingerprint', $key), 0, 32);
        return ['key' => $key, 'fingerprint' => $fingerprint];
    }
}
