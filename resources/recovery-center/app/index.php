<?php

declare(strict_types=1);

use NizamRecovery\Engine\RecoveryEngine;
use NizamRecovery\Support\Config;
use NizamRecovery\Support\Db;
use NizamRecovery\Support\Http;
use NizamRecovery\Support\Lang;
use NizamRecovery\UI\View;

require __DIR__ . '/bootstrap.php';

Http::securityHeaders();
Lang::boot();

/** @var Config $config */
$config = rc_config();

/** Build the engine, or null when the database cannot be reached. */
$engineFor = static function () use ($config): ?RecoveryEngine {
    try {
        return new RecoveryEngine(Db::connect($config), $config);
    } catch (Throwable $e) {
        error_log('recovery-center: db connect: ' . $e->getMessage());
        return null;
    }
};

$path = Http::path();

// ---------------------------------------------------------------------------
// Health probe for the launcher. Never reveals a secret and never needs config.
// ---------------------------------------------------------------------------
if ($path === '/health') {
    $schema = null;
    if ($config->isConfigured()) {
        try {
            $engine = new RecoveryEngine(Db::connect($config), $config);
            $schema = $engine->schemaReady();
        } catch (Throwable) {
            $schema = false;
        }
    }
    Http::json(200, [
        'app' => 'nizam-recovery-center',
        'version' => RC_VERSION,
        'configured' => $config->isConfigured(),
        'schema' => $schema,
        'time' => date(DATE_ATOM),
    ]);
}

// ---------------------------------------------------------------------------
// A missing config is a normal first-run state, not an error.
// ---------------------------------------------------------------------------
if (!$config->isConfigured()) {
    if ($path === '/setup' || $path === '/') {
        View::page('setup', ['config' => $config, 'title' => __rc('setup.title')], 200, 'is-centered');
        exit;
    }
    Http::redirect('/setup');
}

/** @return array<string,mixed>|null */
$flow = static function (): ?array {
    $flow = $_SESSION['rc_flow'] ?? null;
    if (!is_array($flow) || !isset($flow['op'], $flow['code'], $flow['verified_at'])) {
        return null;
    }
    if (time() - (int) $flow['verified_at'] > 900) {
        unset($_SESSION['rc_flow']);
        return null;
    }

    return $flow;
};

$showError = static function (string $key, array $actions = [], string $icon = 'alert', int $status = 200) use ($config): void {
    View::error(
        __rc('error.' . $key . '_title'),
        __rc('error.' . $key . '_lead'),
        $config,
        $actions,
        $icon
    );
    exit;
};

$allowedOps = ['username', 'password', 'both'];
$op = Http::query('op', 'password');
if (!in_array($op, $allowedOps, true)) {
    $op = 'password';
}

// ---------------------------------------------------------------------------
// Routes
// ---------------------------------------------------------------------------
switch (true) {
    case $path === '/':
        View::page('welcome', ['config' => $config, 'title' => __rc('welcome.title')]);
        break;

    case $path === '/recover':
        unset($_SESSION['rc_flow']);
        $notice = '';
        $e = Http::query('e');
        if ($e === 'invalid') {
            $notice = __rc('error.invalid_lead');
        } elseif ($e === 'csrf') {
            $notice = __rc('error.csrf_lead');
        } elseif ($e === 'throttled') {
            $wait = max(1, (int) Http::query('wait', '900'));
            $notice = __rc('error.throttled_lead', ['minutes' => (string) max(1, (int) ceil($wait / 60))]);
        }
        View::page('code', [
            'config' => $config,
            'title' => __rc('code.title'),
            'op' => $op,
            'notice' => $notice,
            'autofocus' => true,
        ]);
        break;

    case $path === '/verify' && Http::isPost():
        if (!Http::checkCsrf()) {
            Http::redirect('/recover', ['op' => $op, 'e' => 'csrf']);
        }
        $postedOp = Http::post('op', 'password');
        $op = in_array($postedOp, $allowedOps, true) ? $postedOp : 'password';
        $engine = $engineFor();
        if ($engine === null) {
            $showError('unavailable', [['label' => __rc('error.retry'), 'href' => '/recover?op=' . $op, 'primary' => true]], 'server-off');
        }
        $result = $engine->verify(Http::post('code'), Http::clientIp());

        if ($result['status'] === RecoveryEngine::OK) {
            session_regenerate_id(true);
            $_SESSION['rc_flow'] = [
                'op' => $op,
                'code' => Http::post('code'),
                'user_id' => $result['user_id'],
                'username' => $result['username'],
                'full_name' => $result['full_name'],
                'role_code' => $result['role_code'],
                'key_prefix' => $result['key_prefix'],
                'verified_at' => time(),
            ];
            Http::redirect('/verified');
        }

        if ($result['status'] === RecoveryEngine::THROTTLED) {
            Http::redirect('/recover', [
                'op' => $op,
                'e' => 'throttled',
                'wait' => (string) ($result['retry_after'] ?? 900),
            ]);
        }

        if ($result['status'] === RecoveryEngine::INVALID) {
            Http::redirect('/recover', ['op' => $op, 'e' => 'invalid']);
        }

        if ($result['status'] === RecoveryEngine::INACTIVE) {
            $showError('inactive', [['label' => __rc('error.contact'), 'href' => '/help', 'primary' => true]], 'x-circle');
        }
        if ($result['status'] === RecoveryEngine::NOT_ELIGIBLE) {
            $showError('not_eligible', [['label' => __rc('error.contact'), 'href' => '/help', 'primary' => true]], 'x-circle');
        }

        $showError('unavailable', [['label' => __rc('error.retry'), 'href' => '/recover?op=' . $op, 'primary' => true]], 'server-off');
        break;

    case $path === '/verified':
        $data = $flow();
        if ($data === null) {
            Http::redirect('/');
        }
        $error = $_SESSION['rc_form_error'] ?? null;
        unset($_SESSION['rc_form_error']);
        View::page('verified', [
            'config' => $config,
            'title' => __rc('password.title'),
            'op' => $data['op'],
            'account' => [
                'username' => (string) $data['username'],
                'full_name' => (string) $data['full_name'],
                'role_code' => (string) $data['role_code'],
            ],
            'error' => is_string($error) && $error !== '' ? $error : null,
        ]);
        break;

    case $path === '/reset' && Http::isPost():
        $data = $flow();
        if ($data === null) {
            Http::redirect('/');
        }
        if (!Http::checkCsrf()) {
            $_SESSION['rc_form_error'] = 'password_required';
            Http::redirect('/verified');
        }
        $op = (string) $data['op'];
        if ($op === 'username') {
            Http::redirect('/verified');
        }

        $engine = $engineFor();
        if ($engine === null) {
            $showError('unavailable', [['label' => __rc('error.retry'), 'href' => '/verified', 'primary' => true]], 'server-off');
        }

        $result = $engine->reset(
            (string) $data['code'],
            Http::post('password'),
            Http::post('password_confirm'),
            Http::clientIp()
        );

        if ($result['status'] === 'policy') {
            $_SESSION['rc_form_error'] = 'policy.' . (string) ($result['error'] ?? 'password_required');
            Http::redirect('/verified');
        }

        if ($result['status'] === RecoveryEngine::OK) {
            $_SESSION['rc_delivery'] = [
                'key' => (string) $result['new_key'],
                'username' => (string) $result['username'],
                'full_name' => (string) $result['full_name'],
                'user_id' => (int) $result['user_id'],
                'printed_at' => date('Y-m-d'),
            ];
            unset($_SESSION['rc_flow']);
            session_regenerate_id(true);
            Http::redirect('/done');
        }

        if ($result['status'] === RecoveryEngine::THROTTLED) {
            unset($_SESSION['rc_flow']);
            Http::redirect('/recover', [
                'op' => $op,
                'e' => 'throttled',
                'wait' => (string) ($result['retry_after'] ?? 900),
            ]);
        }

        if ($result['status'] === RecoveryEngine::INVALID) {
            unset($_SESSION['rc_flow']);
            Http::redirect('/recover', ['op' => $op, 'e' => 'invalid']);
        }

        if ($result['status'] === RecoveryEngine::INACTIVE) {
            unset($_SESSION['rc_flow']);
            $showError('inactive', [['label' => __rc('error.contact'), 'href' => '/help', 'primary' => true]], 'x-circle');
        }

        if ($result['status'] === RecoveryEngine::STORAGE_ERROR) {
            $showError('storage', [['label' => __rc('error.retry'), 'href' => '/verified', 'primary' => true]], 'alert');
        }

        $showError('unavailable', [['label' => __rc('error.retry'), 'href' => '/verified', 'primary' => true]], 'server-off');
        break;

    case $path === '/done':
        $delivery = $_SESSION['rc_delivery'] ?? null;
        if (!is_array($delivery) || !isset($delivery['key'], $delivery['user_id'])) {
            Http::redirect('/');
        }
        View::page('success', [
            'config' => $config,
            'title' => __rc('success.title'),
            'delivery' => $delivery,
        ], 200, 'is-success');
        break;

    case $path === '/done/ack' && Http::isPost():
        if (!Http::checkCsrf()) {
            Http::redirect('/');
        }
        $delivery = $_SESSION['rc_delivery'] ?? null;
        if (is_array($delivery) && isset($delivery['user_id'])) {
            $engine = $engineFor();
            $engine?->markDelivered((int) $delivery['user_id']);
        }
        unset($_SESSION['rc_delivery'], $_SESSION['rc_flow']);
        Http::redirect('/');
        break;

    case $path === '/help':
        View::page('help', ['config' => $config, 'title' => __rc('help.title')]);
        break;

    case $path === '/setup':
        View::page('setup', ['config' => $config, 'title' => __rc('setup.title')], 200, 'is-centered');
        break;

    default:
        View::error(
            __rc('error.not_found_title'),
            __rc('error.not_found_lead'),
            $config,
            [['label' => __rc('common.back'), 'href' => '/', 'primary' => true]],
            'x-circle'
        );
}
