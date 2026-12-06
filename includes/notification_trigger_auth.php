<?php

/**
 * @param string|null $providedToken
 * @param string|null $expectedToken
 * @return bool
 */
function wallos_is_valid_notification_trigger_token($providedToken, $expectedToken)
{
    if (!is_string($providedToken) || !is_string($expectedToken) || $expectedToken === '') {
        return false;
    }

    return hash_equals($expectedToken, $providedToken);
}
