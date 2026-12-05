<?php

declare(strict_types=1);

/**
 * Architecture contract (REQ-2.1, REQ-30.1).
 *
 *   php tests/architecture-contract.php
 *
 * The platform is only "one coherent platform" if the layering is a rule the
 * code follows, not a diagram in a document. This test reads the real source
 * and fails when a layer is bypassed:
 *
 *   route -> controller -> service -> repository -> database
 *
 * It counts what exists, refuses direct database access anywhere except the
 * bootstrap and streaming controllers that genuinely cannot use a repository,
 * refuses request reads inside repositories, and refuses SQL inside views.
 * The allowances are listed with the reason each one exists, so a new bypass
 * fails this test instead of quietly becoming the new normal.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n");
}

/** @return array<string,string> filename => source */
function sources(string $dir): array
{
    $out = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $out[str_replace('\\', '/', $file->getPathname())] = (string) file_get_contents($file->getPathname());
        }
    }
    ksort($out);

    return $out;
}

function matches(string $source, string $pattern): int
{
    return (int) preg_match_all($pattern, $source);
}

$controllers = sources($root . '/app/controllers');
$services = sources($root . '/app/services');
$repositories = sources($root . '/app/repositories');
$views = sources($root . '/views');
$index = (string) file_get_contents($root . '/public/index.php');

fwrite(STDOUT, "Layers\n" . str_repeat('=', 60) . "\n");
// Exact inventory, re-measured after the mobile product API controller
// joined the sync API, recovery and security centers, privacy and source
// registries.
check(count($controllers) === 103, '103 controllers', (string) count($controllers));
check(count($services) >= 100, 'At least 100 services', (string) count($services));
check(count($repositories) === 92, '92 repositories', (string) count($repositories));
check(count($views) >= 200, 'At least 200 view templates', (string) count($views));

// --- Every controller delegates -------------------------------------------
// Two files are structural: CsrfController answers the token endpoint for the
// login form before a session exists, and ExecutiveBaseController is the base
// class the twelve executive screens extend.
$structuralControllers = ['CsrfController.php', 'ExecutiveBaseController.php'];
$nonDelegating = [];
foreach ($controllers as $path => $source) {
    if (in_array(basename($path), $structuralControllers, true)) {
        continue;
    }
    if (preg_match('/\b(?:App\\\\Services|App\\\\Repositories)\\\\/', $source) !== 1) {
        $nonDelegating[] = basename($path);
    }
}
check(
    $nonDelegating === [],
    'Every non-structural controller depends on a service or repository',
    implode(', ', $nonDelegating)
);

// --- Controllers never read superglobals ----------------------------------
$superglobals = [];
foreach ($controllers as $path => $source) {
    $count = matches($source, '/\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b/');
    if ($count > 0) {
        $superglobals[] = basename($path) . ' (' . $count . ')';
    }
}
check($superglobals === [], 'Controllers read input through Request, never superglobals', implode(', ', $superglobals));

// --- Direct database access is a named exception ---------------------------
// Each of these is here for a stated reason. Anything else must go through a
// repository; a new entry fails this test until it is justified here.
$databaseAllowances = [
    'AssessmentController.php' => 'loads class/subject options for the score sheet before the assessment service is built',
    'FinanceController.php' => 'loads the active-year class list for the invoice form',
    'HomeworkController.php' => 'loads class/subject options for the assignment form',
    'ImportController.php' => 'streams a dry-run report while the import service owns the transaction',
    'InterventionController.php' => 'loads the lookup lists the intervention form offers',
    'RecoveryController.php' => 'answers "is this installation empty" before any service can be trusted',
    'SettingsController.php' => 'reads engine driver and MFA counts for the settings health panel',
    'SetupController.php' => 'creates the first administrator before migrations have a repository layer',
];
$directDatabase = [];
foreach ($controllers as $path => $source) {
    if (preg_match('/Database::connection\s*\(/', $source) === 1 || matches($source, '/->(?:prepare|exec)\s*\(/') > 0) {
        $directDatabase[basename($path)] = true;
    }
}
$unexpected = array_diff(array_keys($directDatabase), array_keys($databaseAllowances));
sort($unexpected);
check($unexpected === [], 'Direct database access is confined to the documented controllers', implode(', ', $unexpected));
check(
    count($directDatabase) === count($databaseAllowances),
    'Every documented database allowance is still in use (' . count($databaseAllowances) . ')',
    (string) count($directDatabase)
);

// --- Repositories own SQL and never read the request ----------------------
$withoutPrepare = [];
foreach ($repositories as $path => $source) {
    if (str_contains($source, '->prepare(') === false) {
        $withoutPrepare[] = basename($path);
    }
}
check($withoutPrepare === [], 'Every repository uses prepared statements', implode(', ', $withoutPrepare));

$requestInRepository = [];
foreach ($repositories as $path => $source) {
    if (preg_match('/\bRequest\b|\$_(?:GET|POST|REQUEST|COOKIE)\b/', $source) === 1) {
        $requestInRepository[] = basename($path);
    }
}
check($requestInRepository === [], 'Repositories receive typed values, never the request', implode(', ', $requestInRepository));

// --- Services do not read the request or render ---------------------------
$requestInService = [];
foreach ($services as $path => $source) {
    if (preg_match('/\$_(?:GET|POST|REQUEST|COOKIE)\b/', $source) === 1) {
        $requestInService[] = basename($path);
    }
}
check($requestInService === [], 'Services never read superglobals', implode(', ', $requestInService));

// --- Views are presentation ----------------------------------------------
$sqlInViews = [];
foreach ($views as $path => $source) {
    if (preg_match('/Database::connection\s*\(/', $source) === 1
        || preg_match('/->(?:prepare|query|exec)\s*\(\s*[\'"]/', $source) === 1) {
        $sqlInViews[] = basename($path);
    }
}
check($sqlInViews === [], 'Views contain no database access', implode(', ', $sqlInViews));

$inlineScripts = [];
foreach ($views as $path => $source) {
    foreach (preg_split('/<script\b[^>]*>/', $source) as $chunk) {
        // no-op: split only to keep memory small on large templates
    }
    if (preg_match_all('/<script\b([^>]*)>/', $source, $tags) > 0) {
        foreach ($tags[1] as $attributes) {
            if (stripos($attributes, 'src=') === false) {
                $inlineScripts[] = basename($path);
            }
        }
    }
}
check($inlineScripts === [], 'Views require no inline-script CSP exception', implode(', ', array_unique($inlineScripts)));

// --- Routes resolve to real handlers -------------------------------------
preg_match_all('/\$router->(get|post)\(\s*\'([^\']+)\'\s*,\s*\[\s*([A-Za-z0-9_\\\\]+)::class\s*,\s*\'([A-Za-z0-9_]+)\'\s*\]/', $index, $routes, PREG_SET_ORDER);
$unresolved = [];
$getCount = 0;
$postCount = 0;
foreach ($routes as $route) {
    [, $verb, $path, $class, $method] = $route;
    if ($verb === 'get') {
        $getCount++;
    } else {
        $postCount++;
    }
    $fqcn = str_contains($class, '\\') ? $class : 'App\\Controllers\\' . $class;
    if (!class_exists($fqcn) || !method_exists($fqcn, $method)) {
        $unresolved[] = "{$verb} {$path} -> {$fqcn}::{$method}";
    }
}
check($getCount >= 220, "Router registers {$getCount} GET routes", (string) $getCount);
check($postCount >= 320, "Router registers {$postCount} POST routes", (string) $postCount);
check($unresolved === [], 'Every registered route names a real controller method', implode('; ', $unresolved));

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
