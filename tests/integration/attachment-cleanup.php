<?php

/*
 * Copyright (C) LMS Developers
 * SPDX-License-Identifier: GPL-2.0-only
 *
 * PGDATABASE=... php tests/integration/attachment-cleanup.php
 * Use --stub-locks to isolate cleanup on branches without the lock API fix.
 * Uses libpq environment variables, temporary tables and a private directory.
 */

require_once __DIR__ . '/../../lib/LMSDB.php';
require_once __DIR__ . '/../../lib/LMSDBInterface.php';
require_once __DIR__ . '/../../lib/LMSDBDriverInterface.php';
require_once __DIR__ . '/../../lib/LMSDB_common.class.php';
require_once __DIR__ . '/../../lib/LMSDB_driver_postgres.class.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSManager.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSFileManagerInterface.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSFileManager.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSDocumentManagerInterface.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSDocumentManager.php';
require_once __DIR__ . '/../../lib/LMSCache.php';
require_once __DIR__ . '/../../lib/LMS.class.php';

function check($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

class TestDatabaseWithoutLocks extends LMSDB_driver_postgres
{
    public function AcquireNamedLocks(array $names): bool
    {
        return true;
    }

    public function ReleaseNamedLocks(array $names): void
    {
    }
}

class ThrowingCommitDatabase extends LMSDB_driver_postgres
{
    public function CommitTrans()
    {
        throw new RuntimeException('Simulated commit exception');
    }
}

function database(?string $class = null): LMSDB_driver_postgres
{
    $class ??= STUB_LOCKS ? TestDatabaseWithoutLocks::class : LMSDB_driver_postgres::class;
    $db = new $class('', '', '', getenv('PGDATABASE'));
    check($db->Execute('SET search_path = pg_temp') !== false, 'Connection failed');
    foreach ([
        'CREATE TEMP TABLE filecontainers (id int PRIMARY KEY)',
        'CREATE TEMP TABLE files (id int PRIMARY KEY, containerid int REFERENCES filecontainers ON DELETE CASCADE,
            md5sum text NOT NULL)',
        'CREATE TEMP TABLE documentattachments (id int PRIMARY KEY, docid int, md5sum text NOT NULL)',
        'CREATE TEMP TABLE pinned (fileid int REFERENCES files DEFERRABLE INITIALLY DEFERRED)',
    ] as $sql) {
        check($db->Execute($sql) !== false, $sql);
    }
    return $db;
}

function fixture($db, int $id, string $data): string
{
    $hash = md5($data);
    $dir = DOC_DIR . '/' . substr($hash, 0, 2);
    if (!is_dir($dir)) {
        mkdir($dir, 0700);
    }
    check(file_put_contents("$dir/$hash", $data) === strlen($data), 'Fixture file');
    check($db->Execute('INSERT INTO filecontainers VALUES (?)', [$id]) === 1, 'Container');
    check($db->Execute('INSERT INTO files VALUES (?, ?, ?)', [$id, $id, $hash]) === 1, 'File');
    return "$dir/$hash";
}

check((bool) getenv('PGDATABASE'), 'Set PGDATABASE to a test database');
define('STUB_LOCKS', in_array('--stub-locks', $argv, true));
echo STUB_LOCKS ? "Stubbed named locks\n" : "Native database driver\n";
define('DOC_DIR', sys_get_temp_dir() . '/lms-' . bin2hex(random_bytes(12)));
check(mkdir(DOC_DIR, 0700), 'Temporary directory');
try {
    $db = database();
    $auth = $syslog = null;
    $lms = new LMS($db, $auth, $syslog);
    $manager = new LMSFileManager($db);
    $documents = new LMSDocumentManager($db);

    $path = fixture($db, 1, 'single');
    check($db->BeginTrans() !== false, 'Begin single file deletion');
    check($lms->DeleteFileFromContainer(1, 1), 'Delete single file');
    check(is_file($path) && $lms->commitAttachmentChanges(), 'Commit single file deletion');
    check(!file_exists($path) && $db->GetOne('SELECT COUNT(*) FROM filecontainers') === '0', 'Empty container');
    echo "PASS single file and empty container\n";

    $path = fixture($db, 2, 'external');
    $db->BeginTrans();
    check($lms->DeleteFileFromContainer(2, 2), 'Delete in outer transaction');
    check(is_file($path) && $manager->FileExists(basename($path)) === '0', 'Before COMMIT');
    check($manager->commitAttachmentChanges() && !file_exists($path), 'After COMMIT');
    echo "PASS outer COMMIT across managers\n";

    $path = fixture($db, 3, 'rollback');
    $db->BeginTrans();
    check($manager->DeleteFileFromContainer(3, 3) && is_file($path), 'Before rollback');
    $lms->rollbackAttachmentChanges();
    check(is_file($path) && $manager->FileExists(basename($path)) === '1', 'Rollback restored row');
    // Make a leaked queue entry observable on the next unrelated commit.
    check($db->Execute('DELETE FROM filecontainers WHERE id = 3') === 1, 'Remove reference');
    $db->BeginTrans();
    check($lms->commitAttachmentChanges() && is_file($path), 'Queue survived rollback');
    echo "PASS outer ROLLBACK and connection reuse\n";

    $path = fixture($db, 4, 'failed commit');
    check($db->Execute('INSERT INTO pinned VALUES (4)') === 1, 'Deferred constraint');
    check($db->BeginTrans() !== false, 'Begin deferred constraint test');
    check($lms->DeleteFileFromContainer(4, 4) && is_file($path), 'Delete before deferred check');
    check(!$lms->commitAttachmentChanges(), 'Expected deferred COMMIT failure');
    check(is_file($path) && $manager->FileExists(basename($path)) === '1', 'Failed COMMIT removed file');
    echo "PASS failed COMMIT (deferred foreign key)\n";

    check($db->Execute('DELETE FROM pinned') === 1, 'Remove pin');
    check($db->Execute('DELETE FROM filecontainers WHERE id = 4') === 1, 'Remove file');
    $db->BeginTrans();
    check($lms->commitAttachmentChanges() && is_file($path), 'Queue survived failed COMMIT');

    $path = fixture($db, 10, 'aborted transaction');
    $db->BeginTrans();
    check($manager->DeleteFileContainers('id', 10, false) === 1, 'Delete before SQL failure');
    check($db->Execute('SELECT 1 / 0') === false, 'Expected SQL error');
    check(!$lms->commitAttachmentChanges(), 'Aborted transaction reported success');
    check(is_file($path) && $manager->FileExists(basename($path)) === '1', 'SQL error lost file');
    echo "PASS aborted transaction (#2719)\n";

    $throwing = database(ThrowingCommitDatabase::class);
    $path = fixture($throwing, 12, 'throwing commit');
    $files = new LMSFileManager($throwing);
    check($throwing->BeginTrans() !== false, 'Begin throwing commit test');
    check($files->DeleteFileFromContainer(12, 12), 'Delete before throwing commit');
    try {
        $files->commitAttachmentChanges();
        throw new RuntimeException('Exception missing');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'Simulated commit exception', $e->getMessage());
    }
    check(is_file($path) && $files->FileExists(basename($path)) === '1', 'Exception rollback');
    echo "PASS thrown COMMIT exception and SQL rollback\n";

    $path = fixture($db, 5, 'shared');
    fixture($db, 6, 'shared');
    check($manager->DeleteFileContainer(5) === 1 && is_file($path), 'Other container');
    $db->BeginTrans();
    check($manager->DeleteFileContainers('id', 6, false) === 1 && is_file($path), 'External bulk delete');
    check($db->Execute(
        'INSERT INTO documentattachments VALUES (1, 7, ?), (2, 8, ?)',
        [basename($path), basename($path)]
    ) === 2, 'Document references');
    check($lms->commitAttachmentChanges() && is_file($path), 'New document reference');
    echo "PASS shared containers and reference added before COMMIT\n";

    file_put_contents($path . '.pdf', 'preview');
    foreach ([7, 8] as $id) {
        $db->BeginTrans();
        check($documents->deleteDocumentAttachments($id), 'Delete document attachment');
        check(is_file($path) && is_file($path . '.pdf'), 'Premature cleanup');
        check($lms->commitAttachmentChanges(), 'Commit document deletion');
        check(is_file($path) === ($id === 7) && is_file($path . '.pdf') === ($id === 7), 'Shared PDF');
    }
    echo "PASS shared documents and last PDF reference\n";

    $path = fixture($db, 11, 'document and container');
    file_put_contents($path . '.pdf', 'preview');
    check($db->Execute('INSERT INTO documentattachments VALUES (4, 11, ?)', [basename($path)]) === 1, 'Document');
    $db->BeginTrans();
    check($documents->deleteDocumentAttachments(11) && $lms->commitAttachmentChanges(), 'Delete document');
    check(is_file($path) && !file_exists($path . '.pdf'), 'Container still needs original');
    echo "PASS file reference protects original after PDF cleanup\n";

    $path = fixture($db, 9, 'same digest');
    file_put_contents($path . '.pdf', 'preview');
    check($db->Execute('INSERT INTO documentattachments VALUES (3, 9, ?)', [basename($path)]) === 1, 'Document');
    $db->BeginTrans();
    check($documents->deleteDocumentAttachments(9), 'Queue document');
    check($lms->DeleteFileFromContainer(9, 9), 'Queue file');
    $other = database();
    $other->BeginTrans();
    check((new LMSFileManager($other))->commitAttachmentChanges() && is_file($path), 'Wrong connection');
    check($lms->commitAttachmentChanges() && !file_exists($path) && !file_exists($path . '.pdf'), 'Merged flags');
    echo "PASS per-connection queue and duplicate digest\n";
} finally {
    foreach (glob(DOC_DIR . '/*') as $dir) {
        foreach (glob($dir . '/*') as $file) {
            unlink($file);
        }
        rmdir($dir);
    }
    rmdir(DOC_DIR);
}
