<?php

declare(strict_types=1);

/**
 * Structural route/view integrity.
 *
 * The HTTP suite proves the routes it drives. This check covers the other
 * 250-odd registrations cheaply and statically: every route names a
 * controller method that actually exists, every controller view has a
 * template, and no template is required through a path that cannot resolve.
 * A typo here is a 500 on a screen nobody clicked during review, which is
 * exactly the class of defect a static check catches for free.
 */
$root = dirname(__DIR__);

$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

fwrite(STDOUT, "Route and view integrity\n" . str_repeat('=', 60) . "\n");

$routes = (string) file_get_contents($root . '/public/index.php');
preg_match_all('/\[(\w+Controller)::class,\s*\'(\w+)\'\]/', $routes, $matches, PREG_SET_ORDER);

$missingClasses = [];
$missingMethods = [];
$checked = 0;
foreach ($matches as $match) {
    $checked++;
    $class = $match[1];
    $method = $match[2];
    $file = $root . '/app/controllers/' . $class . '.php';
    if (!is_file($file)) {
        $missingClasses[] = $class;
        continue;
    }
    $source = (string) file_get_contents($file);
    if (preg_match('/\bfunction\s+' . preg_quote($method, '/') . '\s*\(/', $source) !== 1) {
        $missingMethods[] = $class . '::' . $method;
    }
}

check($checked > 300, 'Every registered route was inspected (' . $checked . ' handlers)');
check($missingClasses === [], 'Every route controller file exists' . ($missingClasses === [] ? '' : ': ' . implode(', ', $missingClasses)));
check($missingMethods === [], 'Every route handler method exists' . ($missingMethods === [] ? '' : ': ' . implode(', ', $missingMethods)));

// A route whose name is also a directory in public/ is shadowed by Apache's
// mod_dir before PHP runs: /assets answered 301 on staging and never reached
// the asset register. public/.htaccess must carry the exact-match rewrite.
$htaccess = (string) file_get_contents($root . '/public/.htaccess');
check(
    str_contains($htaccess, 'RewriteRule ^assets/?$ index.php')
    && str_contains($htaccess, 'DirectorySlash Off'),
    'The /assets route is rewritten past the static assets directory'
);

// Every $this->view('x') in a controller must have views/x.php.
$views = [];
$missingViews = [];
foreach (glob($root . '/app/controllers/*.php') ?: [] as $file) {
    $source = (string) file_get_contents($file);
    if (preg_match_all('/\$this->view\(\'([a-zA-Z0-9_\/-]+)\'/', $source, $found) > 0) {
        foreach ($found[1] as $view) {
            $views[$view] = true;
        }
    }
}
foreach (array_keys($views) as $view) {
    if (!is_file($root . '/views/' . $view . '.php')) {
        $missingViews[] = $view;
    }
}
check(count($views) > 40, 'Every controller-rendered view was inspected (' . count($views) . ' views)');
check($missingViews === [], 'Every rendered view has a template' . ($missingViews === [] ? '' : ': ' . implode(', ', $missingViews)));

// Every view's own relative requires must resolve (layout, partials, shared
// fragments). Absolute app paths are out of scope here.
$brokenRequires = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/views', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $source = (string) file_get_contents($file->getPathname());
    if (preg_match_all('/require\s+(?:dirname\(__DIR__\)\s*\.\s*)?\'\/?([a-zA-Z0-9_\/-]+\.php)\'/', $source, $found) > 0) {
        foreach ($found[1] as $relative) {
            // A view requires either its own sibling (partials in the same
            // folder) or a shared fragment through dirname(__DIR__), which
            // resolves to views/. Accept a hit at either root.
            $candidates = [
                $file->getPath() . DIRECTORY_SEPARATOR . $relative,
                dirname($file->getPath()) . DIRECTORY_SEPARATOR . $relative,
                $root . '/views/' . $relative,
                $root . '/' . $relative,
            ];
            $resolved = false;
            foreach ($candidates as $candidate) {
                if (is_file($candidate)) {
                    $resolved = true;
                    break;
                }
            }
            if (!$resolved) {
                $brokenRequires[] = basename($file->getPathname()) . ' -> ' . $relative;
            }
        }
    }
}
check($brokenRequires === [], 'Every view require resolves' . ($brokenRequires === [] ? '' : ': ' . implode(', ', array_slice($brokenRequires, 0, 5))));

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDOUT, '  - ' . $failure . "\n");
    }
    exit(1);
}
fwrite(STDOUT, "PASS: route handlers and view templates resolve\n");
exit(0);
