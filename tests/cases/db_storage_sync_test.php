<?php

require_once WALLOS_ROOT . '/includes/db_storage_sync.php';

wallos_test('database storage sync restores a consistent local SQLite snapshot', function () {
    $directory = WALLOS_TEST_TMP . '/db-storage-' . uniqid('', true);
    mkdir($directory, 0700, true);

    $localFile = $directory . '/local.db';
    $storageFile = $directory . '/mounted/wallos.db';
    $lockFile = wallos_db_storage_lock_file($localFile);
    mkdir(dirname($storageFile), 0700, true);

    $db = new SQLite3($localFile);
    $db->exec('CREATE TABLE user (id INTEGER PRIMARY KEY)');
    $db->exec('CREATE TABLE sample (value TEXT NOT NULL)');
    $insert = $db->prepare('INSERT INTO sample (value) VALUES (:value)');
    $insert->bindValue(':value', 'persisted', SQLITE3_TEXT);
    $insert->execute();
    $db->close();

    assert_true(wallos_sync_database_to_storage($localFile, $storageFile),
        'the local database snapshot is copied to mounted storage');

    unlink($localFile);
    assert_true(wallos_restore_database_from_storage($localFile, $storageFile),
        'the mounted database is restored to the local path');

    $restored = new SQLite3($localFile, SQLITE3_OPEN_READONLY);
    assert_same('persisted', $restored->querySingle('SELECT value FROM sample'),
        'the restored database contains the committed row');
    $restored->close();

    unlink($localFile);
    unlink($storageFile);
    unlink($lockFile);
    rmdir(dirname($storageFile));
    rmdir($directory);
});

wallos_test('database storage restore leaves first-run initialization to Wallos', function () {
    $directory = WALLOS_TEST_TMP . '/db-storage-empty-' . uniqid('', true);
    mkdir($directory, 0700, true);
    mkdir($directory . '/mounted', 0700, true);

    $restored = wallos_restore_database_from_storage(
        $directory . '/local.db',
        $directory . '/mounted/wallos.db'
    );

    assert_same(false, $restored, 'a missing stored database is reported without creating a local database');

    rmdir($directory . '/mounted');
    rmdir($directory);
});
