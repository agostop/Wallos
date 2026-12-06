<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../includes/db_storage_sync.php';

$storageFile = wallos_db_storage_file();
if ($storageFile === null) {
    fwrite(STDERR, "WALLOS_DB_STORAGE_PATH is not configured.\n");
    exit(1);
}

$databaseFile = __DIR__ . '/../../db/wallos.db';
$action = $argv[1] ?? '';

if ($action === 'restore') {
    $restored = wallos_restore_database_from_storage($databaseFile, $storageFile);
    echo $restored ? "Restored Wallos database from mounted storage.\n" : "No stored database found; initializing a new database.\n";
    exit(0);
}

if ($action === 'persist') {
    wallos_sync_database_to_storage($databaseFile, $storageFile);
    echo "Persisted Wallos database to mounted storage.\n";
    exit(0);
}

fwrite(STDERR, "Usage: php sync_storage.php restore|persist\n");
exit(2);
