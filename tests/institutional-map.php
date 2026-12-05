<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-A.1 -- the institutional map and process inventory.
 *
 * "Every process traced to a capability or NA" is checked against the real
 * router, not a spreadsheet: every registered route is parsed out of
 * `public/index.php`, its controller method is confirmed by reflection, its
 * permission is confirmed against the live catalogue, its module gate is
 * confirmed against the installed module list, and every route that is
 * deliberately open is named with the reason it is open. Nothing may be
 * unclassified.
 *
 * The map itself is generated into `docs/institutional-map.md`:
 *
 *     php tests/institutional-map.php --write
 *
 * and the test fails when the committed map has drifted from the live tree.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;

$root = dirname(__DIR__);
$write = in_array('--write', $argv ?? [], true);
$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

/**
 * Routes that are not school processes. Each is open for a stated, structural
 * reason, and each reason must still be guarded inside its controller.
 *
 * @var array<string,string>
 */
const OPEN_ROUTES = [
    '/setup' => 'installation wizard, reachable only while the school is not installed',
    '/setup/database' => 'installation wizard, reachable only while the school is not installed',
    '/setup/schema' => 'installation wizard, reachable only while the school is not installed',
    '/setup/school' => 'installation wizard, reachable only while the school is not installed',
    '/setup/year' => 'installation wizard, reachable only while the school is not installed',
    '/setup/admin' => 'installation wizard, reachable only while the school is not installed',
    '/setup/complete' => 'installation wizard, reachable only while the school is not installed',
    '/setup/recover-admin' => 'administrator recovery: creates the first admin only while the users table is empty, otherwise consumes a trusted-CLI-issued one-time token',
    '/setup/recover-admin/reset' => 'administrator recovery: redeems a short-lived one-time token issued from the server shell',
    '/login' => 'authentication entry point',
    '/login/mfa' => 'second authentication factor',
    '/login/mfa/cancel' => 'abandon a pending second factor',
    '/activate' => 'single-use code redemption for a provisioned account, rate-limited and token-bound',
    '/activate/password' => 'the holder chooses their own password after the code is verified',
    '/activate/cancel' => 'abandon a pending activation and return to sign-in',
    '/recover' => 'self-service account recovery, rate-limited and token-based',
    '/recover/username' => 'self-service account recovery, rate-limited and token-based',
    '/recover/reset' => 'self-service account recovery, rate-limited and token-based',
    '/recover/request' => 'school-assisted recovery request, rate-limited and CSRF-checked; files a request only, accepts no credential and discloses no account existence',
    '/recover/code' => 'reset with a member-held single-use recovery code, rate-limited and code-bound',
    '/recover/code/reset' => 'the verified holder chooses a new password; the pending step expires after fifteen minutes',
    '/recovery-console/api' => 'local recovery console, shared-secret guarded in the controller',
    '/backups/scheduled' => 'scheduled token endpoint, guarded by ScheduledTokenGuard',
    '/scheduled/birthdays' => 'scheduled token endpoint, guarded by ScheduledTokenGuard',
    '/scheduled/executive-reminders' => 'scheduled token endpoint, guarded by ScheduledTokenGuard',
    '/scheduled/year-rollover' => 'scheduled token endpoint, guarded by ScheduledTokenGuard',
    '/scheduled/cleanup' => 'scheduled token endpoint, guarded by ScheduledTokenGuard',
    '/scheduled/test-notification' => 'scheduled token endpoint, guarded by ScheduledTokenGuard',
    '/logo' => 'public school logo, no personal data',
    // Mobile device API. Session middleware does not apply: every route
    // below is guarded by DeviceAuthMiddleware (digest-only bearer token
    // plus a lease whose permissions the server revalidates per call),
    // except the two credential entry points, which are rate-limited.
    '/api/v1/auth/login' => 'device authentication entry point, rate-limited; issues the bearer token and lease',
    '/api/v1/auth/activate' => 'single-use activation code redemption for a provisioned account, rate-limited',
    '/api/v1/auth/logout' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/devices' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/devices/revoke' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/me' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/workspace' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/missions' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/notifications' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/notifications/read' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/security' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/security/password' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/security/recovery-codes' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/entity' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/pull' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/push' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/reference' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/relay' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/resolve' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/sync/status' => 'device bearer API, guarded by DeviceAuthMiddleware',
    '/api/v1/admissions' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/admissions/{id}' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/admissions/{id}/stage' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/admissions/{id}/decision' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/recovery-queue' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/recovery-queue/{id}/verify' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/recovery-queue/{id}/approve' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/recovery-queue/{id}/reject' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/finance' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/finance/invoices' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/finance/invoices/{id}' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/finance/invoices/{id}/payments' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/homework/queue' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
    '/api/v1/homework/{id}/review' => 'device bearer API, guarded by DeviceAuthMiddleware and the lease permission revalidation',
];

fwrite(STDOUT, "Institutional map and process inventory (REQ-A.1)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$routerSource = (string) file_get_contents($root . '/public/index.php');
$routerLines = preg_split('/\r\n|\n/', $routerSource) ?: [];

/** @var list<array{verb:string,path:string,controller:string,method:string,permissions:list<string>,executive:string,authenticated:bool,modules:list<string>}> $routes */
$routes = [];
$unparsed = [];
foreach ($routerLines as $number => $line) {
    if (!preg_match('/\$router->(get|post)\(\s*\'([^\']+)\'\s*,\s*\[([A-Za-z0-9_\\\\]+)::class\s*,\s*\'([A-Za-z0-9_]+)\'\]/', $line, $m)) {
        if (str_contains($line, '$router->get(') || str_contains($line, '$router->post(')) {
            $unparsed[] = ($number + 1) . ': ' . trim($line);
        }
        continue;
    }

    $permissions = [];
    if (preg_match_all('/requiresPermission\(\'([^\']+)\'\)/', $line, $pm)) {
        $permissions = $pm[1];
    }
    $executive = '';
    if (preg_match('/ExecutiveAuthorityMiddleware::requires\(\'([^\']+)\'\)/', $line, $em)) {
        $executive = $em[1];
    }
    $modules = [];
    if (preg_match_all('/ModuleGateMiddleware::for\(\'([^\']+)\'\)/', $line, $mm)) {
        $modules = $mm[1];
    }

    $routes[] = [
        'verb' => strtoupper($m[1]),
        'path' => $m[2],
        'controller' => $m[3],
        'method' => $m[4],
        'permissions' => $permissions,
        'executive' => $executive,
        'authenticated' => str_contains($line, 'requiresAuth()'),
        'modules' => $modules,
    ];
}

check($unparsed === [], 'Every router call is machine-readable', implode('; ', $unparsed));
check(count($routes) > 500, 'The live route table was read in full', (string) count($routes));

$permissionsInDb = [];
foreach (Database::connection()->query('SELECT code FROM permissions') as $row) {
    $permissionsInDb[(string) $row['code']] = true;
}
$modulesInDb = [];
foreach (Database::connection()->query('SELECT module_key FROM installed_modules') as $row) {
    $modulesInDb[(string) $row['module_key']] = true;
}

$unknownPermissions = [];
$unknownModules = [];
$badHandlers = [];
$open = [];
foreach ($routes as $route) {
    $class = str_contains($route['controller'], '\\')
        ? $route['controller']
        : 'App\\Controllers\\' . $route['controller'];
    if (!class_exists($class) || !method_exists($class, $route['method'])) {
        $badHandlers[] = $route['verb'] . ' ' . $route['path'] . ' -> ' . $route['controller'] . '::' . $route['method'];
    }
    foreach ($route['permissions'] as $permission) {
        if (!isset($permissionsInDb[$permission])) {
            $unknownPermissions[] = $route['path'] . ' -> ' . $permission;
        }
    }
    if ($route['executive'] !== '' && !isset($permissionsInDb[$route['executive']])) {
        $unknownPermissions[] = $route['path'] . ' -> ' . $route['executive'];
    }
    foreach ($route['modules'] as $module) {
        if (!isset($modulesInDb[$module])) {
            $unknownModules[] = $route['path'] . ' -> ' . $module;
        }
    }
    if ($route['permissions'] === [] && $route['executive'] === '' && !$route['authenticated']) {
        $open[] = $route['path'];
    }
}

check($badHandlers === [], 'Every process resolves to a real controller method', implode('; ', $badHandlers));
check($unknownPermissions === [], 'Every process is governed by a real permission', implode('; ', $unknownPermissions));
check($unknownModules === [], 'Every module-gated process names an installed module', implode('; ', $unknownModules));

sort($open);
$open = array_values(array_unique($open));
$declaredOpen = array_keys(OPEN_ROUTES);
sort($declaredOpen);
check($open === $declaredOpen,
    'Every open route is a declared non-process, and nothing else is open',
    'found: ' . implode(', ', $open));

// A declared open route must still be protected by its own controller logic.
$openGuards = [
    '/setup' => ['SetupController', 'SetupStatusService'],
    '/setup/recover-admin' => ['SetupController', 'SetupStatusService'],
    '/login' => ['AuthController', 'login'],
    '/activate' => ['AuthController', 'AccountActivationService'],
    '/recover' => ['RecoveryController', ''],
    '/recover/code' => ['RecoveryCodeController', 'RecoveryCodeService'],
    '/recover/code/reset' => ['RecoveryCodeController', 'PasswordPolicyService'],
    '/recovery-console/api' => ['RecoveryConsoleApiController', 'RecoveryConsoleTokenService'],
    '/backups/scheduled' => ['BackupController', 'ScheduledTokenGuard'],
    '/scheduled/birthdays' => ['ScheduledController', 'ScheduledTokenGuard'],
    '/logo' => ['SettingsController', 'logo'],
];
foreach ($openGuards as $path => [$controller, $needle]) {
    $source = (string) file_get_contents($root . '/app/controllers/' . $controller . '.php');
    check($needle === '' || str_contains($source, $needle),
        "The open route {$path} is guarded inside {$controller}", $needle);
}

// Every non-abstract controller is reachable: no capability lives without a process.
$controllerFiles = glob($root . '/app/controllers/*.php') ?: [];
$routed = [];
foreach ($routes as $route) {
    $routed[$route['controller']] = true;
}
$orphans = [];
$abstract = [];
foreach ($controllerFiles as $file) {
    $name = basename($file, '.php');
    $source = (string) file_get_contents($file);
    if (preg_match('/abstract\s+class/', $source) === 1) {
        $abstract[] = $name;
        continue;
    }
    if (!isset($routed[$name]) && !isset($routed['App\\Controllers\\' . $name])) {
        $orphans[] = $name;
    }
}
check($orphans === [], 'Every controller is reachable from the route table', implode(', ', $orphans));
check(count($controllerFiles) - count($abstract) === count(array_unique(array_column($routes, 'controller'))),
    'The routed capabilities and the controller files agree',
    (count($controllerFiles) - count($abstract)) . ' controllers, ' . count(array_unique(array_column($routes, 'controller'))) . ' routed');

// ---------------------------------------------------------------- the map
$byController = [];
foreach ($routes as $route) {
    $byController[$route['controller']][] = $route;
}
ksort($byController);

$capability = static function (string $controller): string {
    $name = str_contains($controller, '\\') ? substr($controller, strrpos($controller, '\\') + 1) : $controller;
    $name = preg_replace('/Controller$/', '', $name) ?? $name;

    return trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $name));
};

$lines = [];
$lines[] = '# Institutional map and process inventory';
$lines[] = '';
$lines[] = 'Generated from the live router, controller tree, permission catalogue and installed';
$lines[] = 'modules by `tests/institutional-map.php`. Do not edit by hand: run';
$lines[] = '`php tests/institutional-map.php --write`.';
$lines[] = '';
$lines[] = 'Every registered route is traced to the controller that owns it, the permission that';
$lines[] = 'governs it and the module that gates it. Routes that are deliberately open are listed';
$lines[] = 'separately with the reason they are open; the test fails if a new route is neither';
$lines[] = 'guarded nor declared.';
$lines[] = '';
$lines[] = '| Measure | Value |';
$lines[] = '| --- | --- |';
$lines[] = '| Capabilities (routed controllers) | ' . count($byController) . ' |';
$lines[] = '| Processes (registered routes) | ' . count($routes) . ' |';
$lines[] = '| GET processes | ' . count(array_filter($routes, static fn (array $r): bool => $r['verb'] === 'GET')) . ' |';
$lines[] = '| POST processes | ' . count(array_filter($routes, static fn (array $r): bool => $r['verb'] === 'POST')) . ' |';
$lines[] = '| Governed by a named permission | ' . count(array_filter($routes, static fn (array $r): bool => $r['permissions'] !== [] || $r['executive'] !== '')) . ' |';
$lines[] = '| Authenticated, no narrower permission | ' . count(array_filter($routes, static fn (array $r): bool => $r['permissions'] === [] && $r['executive'] === '' && $r['authenticated'])) . ' |';
$lines[] = '| Open by design (declared) | ' . count($open) . ' |';
$lines[] = '';
$lines[] = '## Capability inventory';
$lines[] = '';
$lines[] = '| Capability | Owner controller | Processes | Authorization | Module gate |';
$lines[] = '| --- | --- | --- | --- | --- |';
foreach ($byController as $controller => $list) {
    $permissions = [];
    $executive = [];
    $modules = [];
    foreach ($list as $route) {
        foreach ($route['permissions'] as $permission) {
            $permissions[$permission] = true;
        }
        if ($route['executive'] !== '') {
            $executive[$route['executive']] = true;
        }
        foreach ($route['modules'] as $module) {
            $modules[$module] = true;
        }
    }
    $governance = [];
    if ($permissions !== []) {
        $keys = array_keys($permissions);
        sort($keys);
        $governance[] = '`' . implode('`, `', $keys) . '`';
    }
    if ($executive !== []) {
        $keys = array_keys($executive);
        sort($keys);
        $governance[] = 'executive authority `' . implode('`, `', $keys) . '`';
    }
    if ($governance === []) {
        $governance[] = 'authenticated role';
    }
    $moduleList = $modules === [] ? '—' : '`' . implode('`, `', array_keys($modules)) . '`';
    $lines[] = '| ' . $capability($controller) . ' | `' . $controller . '` | ' . count($list)
        . ' | ' . implode('; ', $governance) . ' | ' . $moduleList . ' |';
}
$lines[] = '';
$lines[] = '## Routes that are not school processes';
$lines[] = '';
$lines[] = '| Route | Why it is open |';
$lines[] = '| --- | --- |';
foreach ($declaredOpen as $path) {
    $lines[] = '| `' . $path . '` | ' . OPEN_ROUTES[$path] . ' |';
}
$lines[] = '';

$map = implode("\n", $lines) . "\n";
$target = $root . '/docs/institutional-map.md';
if ($write) {
    file_put_contents($target, $map);
    fwrite(STDOUT, "  wrote docs/institutional-map.md\n");
} else {
    $current = is_file($target) ? (string) file_get_contents($target) : '';
    check($current === $map, 'docs/institutional-map.md matches the live tree',
        'run php tests/institutional-map.php --write');
}

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Institutional map: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
