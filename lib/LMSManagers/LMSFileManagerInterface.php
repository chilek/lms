<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

interface LMSFileManagerInterface
{
    public function checkFileContainerPermission($containerType, $containerId, $fileId = null);

    public function GetFileContainers($type, $id);

    public function GetFile($id);

    public function GetZippedFileContainer($id);

    public function AcquireAttachmentLocks(): bool;

    public function ReleaseAttachmentLocks();

    public function releaseFileContainerLock(): void;

    public function ScheduleAttachmentCleanup($md5sum, bool $document = false);

    public function AddFileContainer(array $params);

    public function UpdateFileContainer(array $params);

    public function commitAttachmentChanges(?int $errorCount = null): bool;

    public function rollbackAttachmentChanges(): void;

    /** The caller must start the transaction and commit or roll back attachment changes. */
    public function DeleteFileFromContainer($containerId, $fileId);

    public function DeleteFileContainer($id);

    public function DeleteFileContainers($type, $resourceid, bool $ownTransaction = true);

    public function FileExists($md5sum);
}
