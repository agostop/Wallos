<?php

require_once WALLOS_ROOT . '/includes/notification_trigger_auth.php';

wallos_test('notification trigger requires an exact secret token', function () {
    $token = 'scheduler-secret';

    assert_true(wallos_is_valid_notification_trigger_token($token, $token),
        'the configured secret token is accepted');
    assert_true(!wallos_is_valid_notification_trigger_token('wrong-token', $token),
        'a different token is rejected');
    assert_true(!wallos_is_valid_notification_trigger_token(null, $token),
        'a missing token is rejected');
    assert_true(!wallos_is_valid_notification_trigger_token($token, null),
        'an unconfigured trigger token rejects requests');
});
