<?php

/**
 * @return string|null
 */
function wallos_db_storage_file()
{
    $path = getenv('WALLOS_DB_STORAGE_PATH');
    if ($path === false && array_key_exists('WALLOS_DB_STORAGE_PATH', $_ENV)) {
        $path = $_ENV['WALLOS_DB_STORAGE_PATH'];
    }
    if ($path === false && array_key_exists('WALLOS_DB_STORAGE_PATH', $_SERVER)) {
        $path = $_SERVER['WALLOS_DB_STORAGE_PATH'];
    }

    $path = trim((string) $path);

    return $path === '' ? null : $path;
}

/**
 * @param string $storageFile
 * @return string
 */
function wallos_db_storage_directory($storageFile)
{
    $directory = dirname($storageFile);

    if (!is_dir($directory) || !is_readable($directory) || !is_writable($directory)) {
        throw new RuntimeException('WALLOS_DB_STORAGE_PATH parent directory must exist and be readable and writable.');
    }

    return $directory;
}

/**
 * @param string $databaseFile
 * @return string
 */
function wallos_db_storage_lock_file($databaseFile)
{
    $databaseIdentity = realpath($databaseFile);
    if ($databaseIdentity === false) {
        $databaseIdentity = $databaseFile;
    }

    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'wallos-db-storage-sync-' . hash('sha256', $databaseIdentity) . '.lock';
}

/**
 * @param string $databaseFile
 * @param string $storageFile
 * @return bool
 */
function wallos_db_storage_paths_match($databaseFile, $storageFile)
{
    $databasePath = realpath($databaseFile);
    $storagePath = realpath($storageFile);

    if ($databasePath !== false && $storagePath !== false) {
        return $databasePath === $storagePath;
    }

    $databaseDirectory = realpath(dirname($databaseFile));
    $storageDirectory = realpath(dirname($storageFile));
    if ($databaseDirectory === false || $storageDirectory === false) {
        return false;
    }

    return $databaseDirectory . DIRECTORY_SEPARATOR . basename($databaseFile)
        === $storageDirectory . DIRECTORY_SEPARATOR . basename($storageFile);
}

/**
 * @param string $databaseFile
 * @param string $storageFile
 * @return bool False when no stored database exists yet.
 */
function wallos_restore_database_from_storage($databaseFile, $storageFile)
{
    wallos_db_storage_directory($storageFile);

    if (wallos_db_storage_paths_match($databaseFile, $storageFile)) {
        throw new RuntimeException('WALLOS_DB_STORAGE_PATH must not point to the local SQLite database file.');
    }

    if (!file_exists($storageFile)) {
        return false;
    }

    if (!is_file($storageFile) || !is_readable($storageFile) || filesize($storageFile) === 0) {
        throw new RuntimeException('The stored Wallos database is not a readable, non-empty file.');
    }

    $temporaryFile = tempnam(dirname($databaseFile), '.wallos-db-restore-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create a local database restore file.');
    }

    try {
        if (!copy($storageFile, $temporaryFile)) {
            throw new RuntimeException('Could not copy the stored Wallos database to local storage.');
        }

        foreach (['-journal', '-wal'] as $suffix) {
            $storedSidecar = $storageFile . $suffix;
            if (!file_exists($storedSidecar)) {
                continue;
            }
            if (!is_file($storedSidecar) || !is_readable($storedSidecar)
                || !copy($storedSidecar, $temporaryFile . $suffix)) {
                throw new RuntimeException('Could not copy a SQLite recovery file from mounted storage.');
            }
        }

        $recoveryDatabase = new SQLite3($temporaryFile);
        $recoveryDatabase->busyTimeout(5000);
        $recoveryDatabase->close();

        $restoredDatabase = new SQLite3($temporaryFile, SQLITE3_OPEN_READONLY);
        try {
            $integrity = $restoredDatabase->querySingle('PRAGMA quick_check(1)');
            $hasUserTable = $restoredDatabase->querySingle(
                "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'user'"
            );
        } finally {
            $restoredDatabase->close();
        }

        if ($integrity !== 'ok' || !$hasUserTable) {
            throw new RuntimeException('The stored Wallos database failed its integrity check.');
        }

        foreach (['-journal', '-wal', '-shm'] as $suffix) {
            $localSidecar = $databaseFile . $suffix;
            if (file_exists($localSidecar) && !unlink($localSidecar)) {
                throw new RuntimeException('Could not remove a stale local SQLite recovery file.');
            }
        }

        if (!rename($temporaryFile, $databaseFile)) {
            throw new RuntimeException('Could not install the stored Wallos database locally.');
        }
    } finally {
        foreach (['', '-journal', '-wal', '-shm'] as $suffix) {
            $temporaryPath = $temporaryFile . $suffix;
            if (file_exists($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    return true;
}

/**
 * Copy a consistent SQLite snapshot to the mounted storage path.
 *
 * @param string $databaseFile
 * @param string $storageFile
 * @return bool
 */
function wallos_sync_database_to_storage($databaseFile, $storageFile)
{
    $storageDirectory = wallos_db_storage_directory($storageFile);

    if (wallos_db_storage_paths_match($databaseFile, $storageFile)) {
        throw new RuntimeException('WALLOS_DB_STORAGE_PATH must not point to the local SQLite database file.');
    }

    $lock = fopen(wallos_db_storage_lock_file($databaseFile), 'c');
    if ($lock === false) {
        throw new RuntimeException('Could not open the local database synchronization lock.');
    }

    $snapshotFile = false;
    $storageTemporaryFile = false;
    $source = null;
    $snapshot = null;

    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock local database synchronization.');
        }

        $snapshotFile = tempnam(sys_get_temp_dir(), 'wallos-db-snapshot-');
        if ($snapshotFile === false) {
            throw new RuntimeException('Could not create a local database snapshot file.');
        }

        $source = new SQLite3($databaseFile, SQLITE3_OPEN_READONLY);
        $snapshot = new SQLite3($snapshotFile, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
        if (!$source->backup($snapshot)) {
            throw new RuntimeException('SQLite could not create a consistent database snapshot.');
        }

        $snapshot->close();
        $snapshot = null;
        $source->close();
        $source = null;

        $storageTemporaryFile = tempnam($storageDirectory, '.wallos-db-upload-');
        if ($storageTemporaryFile === false) {
            throw new RuntimeException('Could not create a temporary file in the mounted storage directory.');
        }

        if (!copy($snapshotFile, $storageTemporaryFile)) {
            throw new RuntimeException('Could not copy the database snapshot to mounted storage.');
        }

        if (!rename($storageTemporaryFile, $storageFile)) {
            throw new RuntimeException('Could not replace the stored Wallos database with the new snapshot.');
        }
        $storageTemporaryFile = false;

        foreach (['-journal', '-wal', '-shm'] as $suffix) {
            $storageSidecar = $storageFile . $suffix;
            if (file_exists($storageSidecar) && !unlink($storageSidecar)) {
                throw new RuntimeException('Could not remove a stale SQLite recovery file from mounted storage.');
            }
        }
    } finally {
        if ($snapshot instanceof SQLite3) {
            $snapshot->close();
        }
        if ($source instanceof SQLite3) {
            $source->close();
        }
        if (is_string($snapshotFile) && file_exists($snapshotFile)) {
            unlink($snapshotFile);
        }
        if (is_string($storageTemporaryFile) && file_exists($storageTemporaryFile)) {
            unlink($storageTemporaryFile);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    return true;
}

/**
 * Register an end-of-request snapshot after a database write or replacement.
 *
 * @param SQLite3 $db
 * @param string $databaseFile
 * @return void
 */
function wallos_register_database_storage_sync($db, $databaseFile)
{
    $storageFile = wallos_db_storage_file();
    if ($storageFile === null) {
        return;
    }

    $realDatabaseFile = realpath($databaseFile);
    if ($realDatabaseFile === false) {
        throw new RuntimeException('Could not resolve the local Wallos database path.');
    }

    if (wallos_db_storage_paths_match($realDatabaseFile, $storageFile)) {
        throw new RuntimeException('WALLOS_DB_STORAGE_PATH must not point to the local SQLite database file.');
    }

    $initialStat = @stat($realDatabaseFile);
    $dirty = false;
    $writeActions = [
        SQLite3::CREATE_INDEX,
        SQLite3::CREATE_TABLE,
        SQLite3::CREATE_TRIGGER,
        SQLite3::CREATE_VIEW,
        SQLite3::DELETE,
        SQLite3::DROP_INDEX,
        SQLite3::DROP_TABLE,
        SQLite3::DROP_TRIGGER,
        SQLite3::DROP_VIEW,
        SQLite3::INSERT,
        SQLite3::UPDATE,
        SQLite3::ALTER_TABLE,
        SQLite3::REINDEX,
        SQLite3::ANALYZE,
        SQLite3::CREATE_VTABLE,
        SQLite3::DROP_VTABLE,
    ];

    if (!$db->setAuthorizer(function ($action, $argument1 = null, $argument2 = null, $databaseName = null) use (&$dirty, $writeActions) {
        if (($databaseName === null || $databaseName === 'main') && in_array($action, $writeActions, true)) {
            $dirty = true;
        } elseif (($databaseName === null || $databaseName === 'main')
            && $action === SQLite3::PRAGMA && $argument2 !== null
            && in_array(strtolower((string) $argument1), [
                'application_id',
                'auto_vacuum',
                'incremental_vacuum',
                'journal_mode',
                'schema_version',
                'secure_delete',
                'user_version',
                'writable_schema',
            ], true)) {
            $dirty = true;
        }

        return SQLite3::OK;
    })) {
        throw new RuntimeException('Could not register the SQLite database write detector.');
    }

    register_shutdown_function(function () use (&$dirty, $initialStat, $realDatabaseFile, $storageFile) {
        clearstatcache(true, $realDatabaseFile);
        $currentStat = @stat($realDatabaseFile);
        $databaseReplaced = $currentStat !== false && $initialStat !== false
            && ($currentStat['dev'] !== $initialStat['dev'] || $currentStat['ino'] !== $initialStat['ino']);

        if (!$dirty && !$databaseReplaced) {
            return;
        }

        try {
            wallos_sync_database_to_storage($realDatabaseFile, $storageFile);
        } catch (Throwable $error) {
            error_log('Wallos database storage sync failed: ' . $error->getMessage());
            if (!headers_sent()) {
                http_response_code(500);
            }
        }
    });
}
