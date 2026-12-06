<?php

/**
 * Nizam -- school-local edge gateway link (TEMPLATE).
 *
 * Copy to config/gateway.php ONLY via `php database/gateway.php provision`,
 * which mints the one-time bearer token against the cloud and writes the
 * real file. The token is a secret: config/gateway.php must never be
 * committed, packaged into a release copy, or shared.
 *
 * While enabled, this installation acts as the school's edge gateway:
 *   - /api/v1/auth/login refuses new device registrations (devices are
 *     provisioned against the cloud, then authenticate here from the replica);
 *   - `php database/gateway.php sync --loop=60` keeps the controlled replica
 *     current and relays locally queued operations to the cloud.
 */
return [
    'enabled' => false,
    'cloud_url' => 'https://your-school-domain.example',
    'device_uid' => '00000000-0000-4000-8000-000000000000',
    'token' => '', // one-time 256-bit bearer token; provision fills this
    'school_id' => 0,
    'name' => 'School gateway',
];