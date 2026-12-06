<?php

require_once __DIR__ . '/../../includes/instance_config.php';
require_once __DIR__ . '/../../includes/notification_trigger_auth.php';

header('Content-Type: text/html; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo 'Method Not Allowed';
    exit;
}

$triggerToken = wallos_env_secret('WALLOS_NOTIFICATION_TRIGGER_TOKEN');
if ($triggerToken['value'] === null) {
    http_response_code(503);
    echo 'Notification trigger is not configured.';
    exit;
}

$providedToken = $_SERVER['HTTP_X_WALLOS_TRIGGER_TOKEN'] ?? null;
if (!wallos_is_valid_notification_trigger_token($providedToken, $triggerToken['value'])) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

// The cron script's regular web-access guard permits an admin session. This
// request has already passed its dedicated secret check above.
define('WALLOS_AUTHORIZED_NOTIFICATION_TRIGGER', true);
require __DIR__ . '/../../endpoints/cronjobs/sendnotifications.php';
