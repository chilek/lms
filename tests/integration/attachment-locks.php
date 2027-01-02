<?php

/*
 * Copyright (C) LMS Developers
 * SPDX-License-Identifier: GPL-2.0-only
 *
 * PGDATABASE=... php tests/integration/attachment-locks.php
 */

require_once __DIR__ . '/../../lib/LMSDB.php';
require_once __DIR__ . '/../../lib/LMSDBInterface.php';
require_once __DIR__ . '/../../lib/LMSDBDriverInterface.php';
require_once __DIR__ . '/../../lib/LMSDB_common.class.php';
require_once __DIR__ . '/../../lib/LMSDB_driver_postgres.class.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSManager.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSFileManagerInterface.php';
require_once __DIR__ . '/../../lib/LMSManagers/LMSFileManager.php';
require_once __DIR__ . '/../../lib/Auth.class.php';

function trans($message)
{
    return $message;
}

function check($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check((bool) getenv('PGDATABASE'), 'Set PGDATABASE to a test database');
define('FILE_CONTAINER_TYPE_PRIVILEGES', ['messageid' => true]);
define('DOC_DIR', sys_get_temp_dir() . '/lms-' . bin2hex(random_bytes(12)));
check(mkdir(DOC_DIR, 0700), 'Temporary directory');
try {
    $db = new LMSDB_driver_postgres('', '', '', getenv('PGDATABASE'));
    $other = new LMSDB_driver_postgres('', '', '', getenv('PGDATABASE'));
    $manager = new LMSFileManager($db);
    foreach ([
        'SET search_path = pg_temp',
        'CREATE TEMP TABLE filecontainers (id serial PRIMARY KEY, messageid int, creationdate bigint,
            creatorid int, description text)',
        'CREATE TEMP TABLE files (containerid int, filename text, contenttype text, md5sum text)',
    ] as $sql) {
        check($db->Execute($sql) !== false, $sql);
    }
    foreach (['CommitTrans', 'RollbackTrans'] as $end) {
        check($db->BeginTrans() !== false, 'Begin transaction');
        foreach ([1, 2] as $id) {
            $manager->AddFileContainer([
                'type' => 'messageid',
                'resourceid' => $id,
                'ownTransaction' => false,
                'description' => 'test',
                'files' => [['name' => 'test.txt', 'type' => 'text/plain', 'data' => 'fixture']],
            ]);
            check(!$other->tryLockByHandle('lms-attachment', LMSDB::LOCK_SESSION), 'Lock released too early');
        }
        check($db->$end() !== false, $end);
        $manager->releaseFileContainerLock();
        check($other->tryLockByHandle('lms-attachment', LMSDB::LOCK_SESSION), 'Lock leaked');
        check($other->UnLockByHandle('lms-attachment'), 'Unlock');
        check($manager->FileExists(md5('fixture')) === '2', 'Unexpected number of references');
        echo "PASS shared session lock across two containers and $end\n";
    }
} finally {
    foreach (glob(DOC_DIR . '/*') as $dir) {
        foreach (glob($dir . '/*') as $file) {
            unlink($file);
        }
        rmdir($dir);
    }
    rmdir(DOC_DIR);
}
