<?php

$secondsInMonth = 30 * 24 * 60 * 60;
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => $secondsInMonth,             
        'httponly' => true,          
        'samesite' => 'Lax'          
    ]);
    session_start();
}

$userId = 0;
if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
    $userId = $_SESSION['userId'];
}

if (php_sapi_name() !== 'cli') {
    $authorizedNotificationTrigger = defined('WALLOS_AUTHORIZED_NOTIFICATION_TRIGGER')
        && WALLOS_AUTHORIZED_NOTIFICATION_TRIGGER === true;
    if ($userId !== 1 && !$authorizedNotificationTrigger) {
        die("Unauthorized");
    }
}

?>