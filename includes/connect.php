<?php
require_once __DIR__ . '/session_identity.php';

$databaseFile = 'db/wallos.db';

$db = new SQLite3($databaseFile);
$db->busyTimeout(5000);

if (!$db) {
    die('Connection to the database failed.');
}

require_once __DIR__ . '/db_storage_sync.php';
wallos_register_database_storage_sync($db, $databaseFile);

?>