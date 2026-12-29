<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2020 LMS Developers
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

interface LMSFileManagerInterface
{
    public function checkFileContainerPermission($containerType, $containerId, $fileId = null);

    public function GetFileContainers($type, $id);

    public function GetFile($id);

    public function GetZippedFileContainer($id);

    public function AcquireAttachmentLocks(array $md5sums): bool;

    public function ReleaseAttachmentLocks(array $md5sums);

    public function ScheduleAttachmentCleanup($md5sum, bool $document = false);

    public function AddFileContainer(array $params);

    public function UpdateFileContainer(array $params);

    public function DeleteFileFromContainer($containerId, $fileId);

    public function DeleteFileContainer($id);

    public function DeleteFileContainers($type, $resourceid);

    public function FileExists($md5sum);
}
