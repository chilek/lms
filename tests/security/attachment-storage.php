<?php

// Standalone regression test: php tests/security/attachment-storage.php
require_once __DIR__ . '/../../lib/LMSDBInterface.php';
require_once __DIR__ . '/../../lib/LMSDB_common.class.php';

class AttachmentTestDB extends LMSDB_common
{
    public $documents = 0;
    public $files = 0;
    public $locks = [];
    public $busy = false;
    public $commitFails = false;

    public function _driver_begintrans()
    {
        return 0;
    }

    public function _driver_committrans()
    {
        return $this->commitFails ? false : 0;
    }

    public function _driver_rollbacktrans()
    {
        return 0;
    }

    protected function lockAttachmentDigest($md5sum): bool
    {
        if ($this->busy) {
            return false;
        }
        $this->locks[$md5sum] = true;
        return true;
    }

    protected function unlockAttachmentDigest($md5sum)
    {
        unset($this->locks[$md5sum]);
    }

    public function GetOne($query = null, ?array $inputarray = null)
    {
        if (empty($this->locks[$inputarray[0]])) {
            throw new RuntimeException('Reference count checked without digest lock');
        }

        return strpos($query, 'documentattachments') !== false ? $this->documents : $this->files;
    }
}

function checkAttachmentStorage($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lms-attachment-test-' . bin2hex(random_bytes(8));
define('DOC_DIR', $root);
$md5sum = md5('shared attachment');
$directory = DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2);
$name = $directory . DIRECTORY_SEPARATOR . $md5sum;
mkdir($directory, 0700, true);
$db = new AttachmentTestDB();
try {
    file_put_contents($name, 'shared attachment');
    file_put_contents($name . '.pdf', 'derived pdf');
    $db->BeginTrans();
    $db->ScheduleAttachmentCleanup($md5sum, true);
    checkAttachmentStorage(file_exists($name), 'File deleted before commit');
    $db->RollbackTrans();
    checkAttachmentStorage(file_exists($name), 'File deleted on rollback');

    $db->BeginTrans();
    checkAttachmentStorage($db->AcquireAttachmentLocks([$md5sum]), 'Could not acquire writer lock');
    $db->ReleaseAttachmentLocks([$md5sum]);
    checkAttachmentStorage(isset($db->locks[$md5sum]), 'Writer lock released inside transaction');
    $db->CommitTrans();
    checkAttachmentStorage(empty($db->locks), 'Writer lock retained after commit');

    $db->BeginTrans();
    $db->ScheduleAttachmentCleanup($md5sum, true);
    $db->commitFails = true;
    checkAttachmentStorage($db->CommitTrans() === false, 'Commit failure was not propagated');
    checkAttachmentStorage(file_exists($name), 'File deleted on failed commit');
    $db->RollbackTrans();
    $db->commitFails = false;

    $db->BeginTrans();
    $db->ScheduleAttachmentCleanup($md5sum, true);
    $db->files = 1;
    $db->CommitTrans();
    checkAttachmentStorage(file_exists($name), 'Document cleanup removed a container attachment');
    checkAttachmentStorage(!file_exists($name . '.pdf'), 'Unreferenced derived PDF retained');

    $db->files = 0;
    $db->documents = 1;
    $db->ScheduleAttachmentCleanup($md5sum);
    checkAttachmentStorage(file_exists($name), 'Container cleanup removed a document attachment');

    $db->documents = 0;
    $db->busy = true;
    $db->ScheduleAttachmentCleanup($md5sum);
    checkAttachmentStorage(file_exists($name), 'Cleanup removed file without acquiring lock');
    $db->busy = false;

    $db->BeginTrans();
    $db->ScheduleAttachmentCleanup($md5sum);
    $db->ScheduleAttachmentCleanup($md5sum);
    $db->CommitTrans();
    checkAttachmentStorage(!file_exists($name), 'Last committed reference did not remove the file');
    checkAttachmentStorage(empty($db->locks), 'Cleanup leaked a digest lock');
    echo "Attachment storage regression test passed\n";
} finally {
    @unlink($name);
    @unlink($name . '.pdf');
    @rmdir($directory);
    @rmdir($root);
}
