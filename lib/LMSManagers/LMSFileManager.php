<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class LMSFileManager extends LMSManager implements LMSFileManagerInterface
{
    // Managers sharing a connection also share its pending attachment deletions.
    private static ?WeakMap $pendingAttachments = null;
    private bool $containerLockHeld = false;

    public function checkFileContainerPermission($containerType, $containerId, $fileId = null)
    {
        if (!isset(FILE_CONTAINER_TYPE_PRIVILEGES[$containerType])) {
            return false;
        }

        $containerId = intval($containerId);
        if ($containerId <= 0) {
            return false;
        }

        if ($fileId === null) {
            $result = $this->db->GetOne(
                'SELECT
                    c.id
                FROM filecontainers c
                WHERE
                    c.id = ?
                    AND c.' . $containerType . ' IS NOT NULL',
                [
                    $containerId,
                ]
            );
        } else {
            $fileId = intval($fileId);
            if ($fileId <= 0) {
                return false;
            }

            $result = $this->db->GetOne(
                'SELECT
                    f.id
                FROM filecontainers c
                JOIN files f ON f.containerid = c.id
                WHERE
                    c.id = ?
                    AND c.' . $containerType . ' IS NOT NULL
                    AND f.id = ?',
                [
                    $containerId,
                    $fileId,
                ]
            );
        }

        return !empty($result);
    }

    public function GetFileContainers($type, $id)
    {
        if (!preg_match('/^[a-z0-9_]+$/', $type)) {
            return null;
        }

        if (is_array($id)) {
            $id = Utils::filterIntegers($id);
            if (empty($id)) {
                return null;
            }

            $containerFiles = $this->db->GetAll(
                'SELECT
                    c.*,
                    u.name AS creatorname,
                    f.*,
                    f.id AS fileid
                FROM filecontainers c
                JOIN files f ON f.containerid = c.id
                LEFT JOIN vusers u ON u.id = c.creatorid
                WHERE c.' . $type . ' IN ?',
                [
                    $id,
                ]
            );

            if (empty($containerFiles)) {
                return null;
            }

            $result = [];

            foreach ($containerFiles as $containerFile) {
                if (!isset($result[$containerFile[$type]])) {
                    $result[$containerFile[$type]] = [];
                }

                if (!isset($result[$containerFile[$type]][$containerFile['containerid']])) {
                    $result[$containerFile[$type]][$containerFile['containerid']] = [
                        'creationdate' => $containerFile['creationdate'],
                        'creatorid' => $containerFile['creatorid'],
                        'netdevid' => $containerFile['netdevid'],
                        'netnodeid' => $containerFile['netnodeid'],
                        'messageid' => $containerFile['messageid'],
                        'netdevmodelid' => $containerFile['netdevmodelid'],
                        'description' => wordwrap($containerFile['description'], 120, '<br>', true),
                        'files' => [],
                        'images' => [],
                    ];
                }

                $filepath = DOC_DIR . DIRECTORY_SEPARATOR
                    . substr($containerFile['md5sum'], 0, 2)
                    . DIRECTORY_SEPARATOR . $containerFile['md5sum'];

                $result[$containerFile[$type]][$containerFile['containerid']]['files'][] = [
                    'id' => $containerFile['fileid'],
                    'containerid' => $containerFile['containerid'],
                    'filename' => $containerFile['filename'],
                    'contenttype' => $containerFile['contenttype'],
                    'md5sum' => $containerFile['md5sum'],
                    'size' => filesize($filepath),
                ];

                if (strpos($containerFile['contenttype'], 'image') === 0) {
                    $url = '?m=attachments&type=' . $type . '&attachmentaction=viewfile&id='
                        . $containerFile['containerid'] . '&fileid=' . $containerFile['fileid'] . '&api=1';
                    $result[$containerFile[$type]][$containerFile['containerid']]['images'][] = [
                        'image' => $url,
                        'thumb' => $url . '&thumbnail=200',
                        'title' => $containerFile['filename'],
                    ];
                }
            }

            return $result;
        } else {
            if (!preg_match('/^[0-9]+$/', $id)) {
                return null;
            }

            $result = $this->db->GetAll(
                'SELECT
                    c.*,
                    u.name AS creatorname
                FROM filecontainers c
                LEFT JOIN vusers u ON u.id = c.creatorid
                WHERE c.' . $type . ' = ?',
                array($id)
            );
            if (empty($result)) {
                return null;
            }

            foreach ($result as &$container) {
                $container['description'] = wordwrap($container['description'], 120, '<br>', true);
                $container['files'] = $this->db->GetAll(
                    'SELECT *
                    FROM files
                    WHERE containerid = ?',
                    array($container['id'])
                );

                $container['images'] = array();
                foreach ($container['files'] as &$file) {
                    $filepath = DOC_DIR . DIRECTORY_SEPARATOR
                        . substr($file['md5sum'], 0, 2)
                        . DIRECTORY_SEPARATOR . $file['md5sum'];
                    $file['size'] = filesize($filepath);

                    if (strpos($file['contenttype'], 'image') === 0) {
                        $url = '?m=attachments&type=' . $type . '&attachmentaction=viewfile&id='
                            . $container['id'] . '&fileid=' . $file['id'] . '&api=1';
                        $container['images'][] = array(
                            'image' => $url,
                            'thumb' => $url . '&thumbnail=200',
                            'title' => $file['filename'],
                        );
                    }
                }
                unset($file);
            }
            unset($container);

            return $result;
        }
    }

    public function GetFile($id)
    {
        if (!preg_match('/^[0-9]+$/', $id)) {
            return null;
        }

        $file = $this->db->GetRow('SELECT * FROM files WHERE id = ?', array($id));
        if (empty($file)) {
            return null;
        }

        $file['filepath'] = DOC_DIR . DIRECTORY_SEPARATOR . substr($file['md5sum'], 0, 2) . DIRECTORY_SEPARATOR . $file['md5sum'];

        return $file;
    }

    public function GetZippedFileContainer($id)
    {
        if (!preg_match('/^[0-9]+$/', $id)) {
            return null;
        }

        $container = $this->db->GetRow('SELECT *
			FROM filecontainers
			WHERE id = ?', array($id));
        if (empty($container)) {
            return null;
        }

        $files = $this->db->GetAll('SELECT *
			FROM files
			WHERE containerid = ?', array($id));
        if (empty($files)) {
            return null;
        }

        $zipname = mb_substr($container['description'], 0, 20);
        $zipname = preg_replace('/[^a-zA-Z0-9\._]/', '_', $zipname) . '.zip';

        if (!extension_loaded('zip')) {
            die('<B>Zip extension not loaded! In order to use this extension you must compile PHP with zip support by using the --enable-zip configure option. </B>');
        }

        $filename = tempnam(sys_get_temp_dir(), 'LMS_ZIPPED_CONTAINER_');
        if ($filename === false) {
            return null;
        }
        $zip = new ZipArchive();
        try {
            if ($zip->open($filename, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return null;
            }
            foreach ($files as $file) {
                $filepath = DOC_DIR . DIRECTORY_SEPARATOR . substr($file['md5sum'], 0, 2) . DIRECTORY_SEPARATOR . $file['md5sum'];
                if (!@$zip->addFile($filepath, $file['filename'])) {
                    return null;
                }
            }
            if (!@$zip->close() || !is_file($filename)) {
                return null;
            }

            // send zip archive package to web browser
            header('Content-type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zipname . '"');
            header('Pragma: public');
            readfile($filename);
        } finally {
            unset($zip);
            if (file_exists($filename)) {
                unlink($filename);
            }
        }
    }

    public function AcquireAttachmentLocks(): bool
    {
        return $this->db->LockByHandle('lms-attachment', LMSDB::LOCK_SESSION);
    }

    public function ReleaseAttachmentLocks()
    {
        $this->db->UnLockByHandle('lms-attachment');
    }

    public function releaseFileContainerLock(): void
    {
        if ($this->containerLockHeld) {
            $this->ReleaseAttachmentLocks();
            $this->containerLockHeld = false;
        }
    }

    /**
     * Only queue digests after their references have been removed.
     * Recheck committed references while holding the same lock as writers.
     */
    public function ScheduleAttachmentCleanup($md5sum, bool $document = false)
    {
        if (!is_string($md5sum) || !preg_match('/^[a-f0-9]{32}$/D', $md5sum)) {
            return;
        }

        self::$pendingAttachments ??= new WeakMap();
        self::$pendingAttachments[$this->db] ??= [];
        self::$pendingAttachments[$this->db][$md5sum] = $document
            || (self::$pendingAttachments[$this->db][$md5sum] ?? false);
    }

    public function rollbackAttachmentChanges(): void
    {
        unset(self::$pendingAttachments[$this->db]);
        $this->db->RollbackTrans();
    }

    public function commitAttachmentChanges(): bool
    {
        // Detach the batch even if COMMIT fails or throws.
        $attachments = self::$pendingAttachments[$this->db] ?? [];
        unset(self::$pendingAttachments[$this->db]);
        $committed = false;
        try {
            $committed = $this->db->CommitTrans() !== false;
        } finally {
            if (!$committed) {
                $this->db->RollbackTrans();
            }
        }

        if ($committed && $attachments) {
            $this->deleteAttachments($attachments);
        }

        return $committed;
    }

    private function deleteAttachments(array $attachments): void
    {
        if (!$this->AcquireAttachmentLocks()) {
            error_log('LMS: cannot lock attachments for cleanup');
            return;
        }

        try {
            $document_manager = new LMSDocumentManager($this->db, $this->auth, $this->cache, $this->syslog);
            foreach ($attachments as $md5sum => $document) {
                if ((string) $document_manager->DocumentAttachmentExists($md5sum) !== '0') {
                    continue;
                }

                $name = DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2) . DIRECTORY_SEPARATOR . $md5sum;
                if ($document) {
                    @unlink($name . '.pdf');
                }
                if ((string) $this->FileExists($md5sum) === '0') {
                    @unlink($name);
                }
            }
        } finally {
            $this->ReleaseAttachmentLocks();
        }
    }

    /**
     * @param array $params
     *      description - string - container description
     *      files - array() of file description structures
     *          if 'data' component of file structure is defined then we treat it as file contents
     *      type - string - type of assigned resource (customerid, netdevid, netnodeid, etc.)
     */
    public function AddFileContainer(array $params)
    {
        if (!isset($params['type'], $params['resourceid'], FILE_CONTAINER_TYPE_PRIVILEGES[$params['type']])
            || !preg_match('/^[0-9]+$/', $params['resourceid']) || empty($params['files'])) {
            return null;
        }

        $files = $params['files'];
        foreach ($files as &$file) {
            $file['md5sum'] = isset($file['data']) ? md5($file['data']) : @md5_file($file['name']);
        }
        unset($file);

        $ownTransaction = $params['ownTransaction'] ?? true;
        if (($ownTransaction || !$this->containerLockHeld) && !$this->AcquireAttachmentLocks()) {
            die(trans('Cannot lock attachment files!'));
        }
        if (!$ownTransaction) {
            // The caller releases this lock once, after its transaction ends.
            $this->containerLockHeld = true;
        }

        if ($ownTransaction && $this->db->BeginTrans() === false) {
            $this->ReleaseAttachmentLocks();
            return false;
        }

        $error = null;
        try {
            if ($this->db->Execute(
                'INSERT INTO filecontainers (' . $params['type'] . ', creationdate, creatorid,
                description) VALUES (?, ?NOW?, ?, ?)',
                [$params['resourceid'], Auth::GetCurrentUser(), $params['description']]
            ) !== 1) {
                throw new RuntimeException(trans('Cannot save file container!'));
            }

            $containerid = $this->db->GetLastInsertID('filecontainers');
            if (empty($containerid)) {
                throw new RuntimeException(trans('Cannot save file container!'));
            }

            $stored = [];
            foreach ($files as $file) {
                $md5sum = $file['md5sum'];
                $error = $this->StoreAttachmentFile($md5sum, $file['name'], $file['data'] ?? null);
                if ($error !== null) {
                    throw new RuntimeException($error);
                }

                // The container has a unique key on (containerid, md5sum).
                if (isset($stored[$md5sum])) {
                    continue;
                }

                if ($this->db->Execute(
                    'INSERT INTO files (containerid, filename, contenttype, md5sum) VALUES (?, ?, ?, ?)',
                    [$containerid, basename($file['name']), $file['type'], $md5sum]
                ) !== 1) {
                    throw new RuntimeException(trans('Cannot save file container!'));
                }
                $stored[$md5sum] = true;
            }

            if ($ownTransaction && $this->db->CommitTrans() === false) {
                throw new RuntimeException(trans('Cannot save file container!'));
            }
        } catch (RuntimeException $e) {
            if ($ownTransaction) {
                $this->db->RollbackTrans();
            }
            $error = $e->getMessage();
        } finally {
            if ($ownTransaction) {
                $this->ReleaseAttachmentLocks();
            }
        }

        if ($error !== null) {
            // Existing callers expect upload errors to abort the request.
            die($error);
        }
    }

    /**
     * The caller must hold the attachment lock until the reference is committed.
     * Never overwrite a shared blob. Verify size and SHA-256 even for an
     * existing orphan, and publish new contents by an atomic same-directory
     * rename, so a failed copy cannot leave a partial canonical file.
     */
    public function StoreAttachmentFile($md5sum, $source, $data = null)
    {
        if (!is_string($md5sum) || !preg_match('/^[a-f0-9]{32}$/D', $md5sum)) {
            return trans('Cannot save file container!');
        }

        $path = DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2);
        $name = $path . DIRECTORY_SEPARATOR . $md5sum;
        $error = trans('Can\'t save file in "$a" directory!', $path);

        if ($data === null) {
            clearstatcache(true, $source);
            $size = @filesize($source);
            $sha256sum = @hash_file('sha256', $source);
            $sourceMd5 = @md5_file($source);
        } else {
            $size = strlen($data);
            $sha256sum = hash('sha256', $data);
            $sourceMd5 = md5($data);
        }

        if ($size === false || $sha256sum === false || $sourceMd5 !== $md5sum) {
            return $error;
        }

        clearstatcache(true, $name);
        if (file_exists($name)) {
            if (!is_file($name) || @filesize($name) !== $size || @hash_file('sha256', $name) !== $sha256sum) {
                return trans('Specified file exists in database!');
            }

            return null;
        }

        if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) {
            return $error;
        }

        $temporary = @tempnam($path, '.lms-attachment-');
        if ($temporary === false) {
            return $error;
        }

        try {
            if ($data === null) {
                $saved = @copy($source, $temporary);
            } else {
                $saved = @file_put_contents($temporary, $data) === $size;
            }

            clearstatcache(true, $temporary);
            if (!$saved || @filesize($temporary) !== $size
                || @hash_file('sha256', $temporary) !== $sha256sum
                || !@rename($temporary, $name)) {
                return $error;
            }
        } finally {
            if (file_exists($temporary)) {
                @unlink($temporary);
            }
        }

        return null;
    }

    /**
     * @param array $params
     *      id - integer - container id
     *      description - string - container description
     */
    public function UpdateFileContainer(array $params)
    {
        if (!isset($params['id']) || !preg_match('/^[0-9]+$/', $params['id'])) {
            return null;
        }

        return $this->db->Execute(
            'UPDATE filecontainers SET description = ? WHERE id = ?',
            array($params['description'], $params['id'])
        );
    }

    protected function DeleteFileByMD5SUM($md5sum)
    {
        $this->ScheduleAttachmentCleanup($md5sum);
    }

    public function DeleteFileFromContainer($containerId, $fileId, bool $ownTransaction = true)
    {
        if ($ownTransaction && $this->db->BeginTrans() === false) {
            return false;
        }

        $params = [$containerId, $fileId];
        $md5sum = $this->db->GetOne(
            'SELECT f.md5sum
            FROM filecontainers c
            JOIN files f ON f.containerid = c.id
            WHERE c.id = ?
                AND f.id = ?
            FOR UPDATE',
            $params
        );

        if (!$md5sum) {
            if ($ownTransaction) {
                $this->db->RollbackTrans();
            }
            return false;
        }

        $deletedFiles = $this->db->Execute(
            'DELETE FROM files WHERE containerid = ? AND id = ?',
            $params
        );
        if ($deletedFiles !== 1) {
            if ($ownTransaction) {
                $this->db->RollbackTrans();
            }
            return false;
        }

        $deletedContainers = $this->db->Execute(
            'DELETE FROM filecontainers
            WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM files WHERE containerid = filecontainers.id)',
            [$containerId]
        );
        if ($deletedContainers === false) {
            if ($ownTransaction) {
                $this->db->RollbackTrans();
            }
            return false;
        }

        $this->DeleteFileByMD5SUM($md5sum);
        return !$ownTransaction || $this->commitAttachmentChanges();
    }

    public function DeleteFileContainer($id)
    {
        return $this->DeleteFileContainers('id', $id);
    }

    public function DeleteFileContainers($type, $resourceid, bool $ownTransaction = true)
    {
        if (!preg_match('/^[a-z0-9_]+$/', $type)
            || !preg_match('/^[0-9]+$/', $resourceid)) {
            return null;
        }

        if ($ownTransaction && $this->db->BeginTrans() === false) {
            return false;
        }

        // Lock the selected containers before collecting their file digests.
        // Delete those same containers, not containers added after the scan.
        if ($this->db->Execute(
            'SELECT id FROM filecontainers WHERE ' . $type . ' = ? ORDER BY id FOR UPDATE',
            [$resourceid]
        ) === false) {
            if ($ownTransaction) {
                $this->db->RollbackTrans();
            }
            return false;
        }

        $ids = $this->db->GetCol();
        $deleted = 0;
        if (!empty($ids)) {
            if ($this->db->Execute('SELECT md5sum FROM files WHERE containerid IN ? FOR UPDATE', [$ids]) === false) {
                if ($ownTransaction) {
                    $this->db->RollbackTrans();
                }
                return false;
            }

            $md5sums = $this->db->GetCol() ?: [];
            $deleted = $this->db->Execute('DELETE FROM filecontainers WHERE id IN ?', [$ids]);
            if ($deleted === false) {
                if ($ownTransaction) {
                    $this->db->RollbackTrans();
                }
                return false;
            }

            foreach (array_unique($md5sums) as $md5sum) {
                $this->DeleteFileByMD5SUM($md5sum);
            }
        }

        if ($ownTransaction && !$this->commitAttachmentChanges()) {
            return false;
        }

        return $deleted;
    }

    public function FileExists($md5sum)
    {
        return $this->db->GetOne('SELECT COUNT(containerid) FROM files WHERE md5sum = ?', array($md5sum));
    }
}
