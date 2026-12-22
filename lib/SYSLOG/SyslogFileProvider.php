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
use SYSLOG;

class SyslogFileProvider implements SyslogProviderInterface
{
    private string $filename;
    private array $transaction = [];
    private $stream = null;
    private ?array $streamStat = null;

    public function __construct(string $filename)
    {
        $this->filename = $filename;
    }

    public function __destruct()
    {
        $this->closeStream();
    }

    private function closeStream(): void
    {
        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }
        $this->stream = null;
        $this->streamStat = null;
    }

    private static function isSafeFile(array $stat): bool
    {
        return ($stat['mode'] & 0170000) === 0100000
            && in_array($stat['mode'] & 07777, [0600, 0640], true);
    }

    private function getStream()
    {
        clearstatcache(true, $this->filename);
        $stat = strpos($this->filename, '://') === false ? @stat($this->filename) : false;
        if ($stat === false || !self::isSafeFile($stat)) {
            $this->closeStream();
            throw new RuntimeException('Audit log must be an existing regular file with safe permissions');
        }

        if (is_resource($this->stream) && $this->streamStat['dev'] === $stat['dev']
            && $this->streamStat['ino'] === $stat['ino']
            && $this->streamStat['uid'] === $stat['uid']
            && $this->streamStat['gid'] === $stat['gid']
            && $this->streamStat['mode'] === $stat['mode']
        ) {
            return $this->stream;
        }

        $this->closeStream();
        $stream = @fopen($this->filename, 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open audit log');
        }
        $opened = @fstat($stream);
        if ($opened === false || !self::isSafeFile($opened)
            || $opened['dev'] !== $stat['dev'] || $opened['ino'] !== $stat['ino']
        ) {
            @fclose($stream);
            throw new RuntimeException('Audit log changed while opening');
        }
        $this->stream = $stream;
        $this->streamStat = $opened;
        return $this->stream;
    }

    public function newTransaction($module, $userid): void
    {
        $this->transaction = [
            'id' => bin2hex(random_bytes(16)),
            'time' => time(),
            'userid' => $userid,
            'module' => $module,
        ];
    }

    private const SENSITIVE_FIELDS = [
        'passwd',
        'password',
        'netpasswd',
        'netpassword',
        'pin',
        'twofactorauthsecretkey',
        'authcode',
        'otp',
        'totp',
        'secret',
        'secretkey',
        'privatekey',
        'passphrase',
        'token',
        'apikey',
        'accesstoken',
        'refreshtoken',
        'clientsecret',
        'sessiontoken',
        'pintoken',
        'sharedsecret',
    ];

    private static function redactFields(array $fields, bool $isConfig): array
    {
        foreach ($fields as &$field) {
            $name = strtolower(str_replace(['_', '-'], '', (string) $field['name']));
            if (in_array($name, self::SENSITIVE_FIELDS, true) || ($isConfig && $name === 'value')) {
                $field['value'] = '***';
            }
        }
        unset($field);
        return $fields;
    }

    public function addMessage($resource, $operation, array $data, array $keys): void
    {
        $isConfig = $resource == SYSLOG::RES_UICONF;
        $record = json_encode([
            'transaction' => $this->transaction,
            'resource' => $resource,
            'operation' => $operation,
            'keys' => self::redactFields($keys, $isConfig),
            'data' => self::redactFields($data, $isConfig),
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR | JSON_HEX_TAG) . PHP_EOL;

        $stream = $this->getStream();
        if (!@flock($stream, LOCK_EX)) {
            $this->closeStream();
            throw new RuntimeException('Unable to lock audit log');
        }
        try {
            if (@fseek($stream, 0, SEEK_END) !== 0) {
                throw new RuntimeException('Unable to seek audit log');
            }
            $offset = @ftell($stream);
            if ($offset === false) {
                throw new RuntimeException('Unable to determine audit log position');
            }
            if (@fwrite($stream, $record) !== strlen($record) || !@fflush($stream)) {
                @ftruncate($stream, $offset);
                throw new RuntimeException('Unable to append complete audit record');
            }
        } finally {
            if (!@flock($stream, LOCK_UN)) {
                $this->closeStream();
            }
        }
    }
}
