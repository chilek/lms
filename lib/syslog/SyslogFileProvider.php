<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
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

    private static function redactFields($resource, array $fields): array
    {
        foreach ($fields as &$field) {
            if (!empty($field['sensitive']) || SYSLOG::isSensitiveProperty($resource, $field['name'])) {
                $field['value'] = '***';
            }
            unset($field['sensitive']);
        }
        unset($field);
        return $fields;
    }

    public function addMessage(int $resource, int $operation, array $data, array $keys): void
    {
        $record = json_encode([
            'transaction' => $this->transaction,
            'resource' => $resource,
            'operation' => $operation,
            'keys' => self::redactFields($resource, $keys),
            'data' => self::redactFields($resource, $data),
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
