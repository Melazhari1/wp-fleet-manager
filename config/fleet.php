<?php

return [
    // Seconds to wait after an update before checking the pages. PHP's opcache
    // can serve the old code for a moment, which would hide a broken update.
    'settle_seconds' => (int) env('FLEET_SETTLE_SECONDS', 4),

    // A page is tried this many times before it counts as broken.
    'check_attempts' => (int) env('FLEET_CHECK_ATTEMPTS', 3),
    'check_retry_ms' => (int) env('FLEET_CHECK_RETRY_MS', 2000),

    // Backups kept on each server. Older ones are deleted after a good update.
    'keep_backups' => max(1, (int) env('FLEET_KEEP_BACKUPS', 5)),
];
