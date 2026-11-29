<?php

declare(strict_types=1);

/**
 * Interface contract: no dead links, no dead forms, no placeholders
 * (REQ-32.25, REQ-32.26, REQ-20.3 in part).
 *
 *   php tests/dead-actions.php
 *
 * Reading the screens is not enough to prove a control works, but it is enough
 * to prove the opposite: that nothing on a screen points at a route which does
 * not exist, that no POST form posts to nowhere, and that every POST form
 * carries a CSRF token. This test reads the real templates and the real router
 * registration and cross-checks them.
 *
 * "Resolves" means the literal destination is a registered route, or a prefix
 * of one (the id segment is interpolated by PHP in the template), or one of the
 * few endpoints the front controller answers before the router sees the request
 * (the locale switch).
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

$index = (string) file_get_contents($root . '/public/index.php');
preg_match_all('/\$router->(get|post)\(\s*\'([^\']+)\'/', $index, $routeMatches, PREG_SET_ORDER);
$routes = ['get' => [], 'post' => []];
foreach ($routeMatches as [, $verb, $path]) {
    $routes[$verb][] = rtrim($path, '/') === '' ? '/' : rtrim($path, '/');
}

/** Endpoints answered in the front controller before route dispatch. */
$preRouter = ['/lang'];

function resolves(string $target, array $candidates): bool
{
    global $preRouter;
    $target = rtrim($target, '/');
    if ($target === '') {
        return true;
    }
    if (in_array($target, $preRouter, true)) {
        return true;
    }
    foreach ($candidates as $candidate) {
        if ($candidate === $target || str_starts_with($candidate, $target . '/')) {
            return true;
        }
    }

    return false;
}

$views = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/views', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $views[str_replace('\\', '/', $file->getPathname())] = (string) file_get_contents($file->getPathname());
    }
}
ksort($views);

// --- GET links ------------------------------------------------------------
$getLinks = [];
$deadLinks = [];
foreach ($views as $path => $source) {
    if (preg_match_all('/href="(\/[^"#?]*)"/', $source, $matches) === 0) {
        continue;
    }
    foreach ($matches[1] as $literal) {
        if (str_starts_with($literal, '/assets/') || str_starts_with($literal, '/favicon')
            || str_starts_with($literal, '/manifest.json') || str_starts_with($literal, '/apple-touch')) {
            continue;
        }
        // PHP interpolation begins at "<"; the prefix before it is the stable
        // part of the destination.
        $prefix = rtrim(explode('<', $literal)[0], '/');
        if ($prefix === '') {
            continue;
        }
        $getLinks[$prefix] = true;
        if (!resolves($prefix, $routes['get'])) {
            $deadLinks[$path . ' -> ' . $prefix] = true;
        }
    }
}
ksort($getLinks);
$deadLinks = array_keys($deadLinks);
sort($deadLinks);
check(count($getLinks) >= 120, count($getLinks) . ' static internal link destinations found');
check($deadLinks === [], 'Every internal link resolves to a real GET route', implode('; ', $deadLinks));

// --- POST forms -----------------------------------------------------------
$postForms = 0;
$selfPosting = 0;
$postTargets = [];
$deadForms = [];
$formsWithoutCsrf = [];
foreach ($views as $path => $source) {
    if (preg_match_all('/<form\b/', $source, $matches, PREG_OFFSET_CAPTURE) === 0) {
        continue;
    }
    foreach ($matches[0] as [, $offset]) {
        // Read the opening region rather than a parsed tag: an action value may
        // contain a PHP block with its own ">", so a simple <form[^>]*> stops
        // before the closing quote.
        $window = substr($source, $offset, 700);
        if (preg_match('/^<form\b[^>]{0,400}method="post"/s', $window) !== 1) {
            continue;
        }
        $postForms++;
        if (preg_match('/action="([^"]*)"/', substr($window, 0, 500), $action) !== 1) {
            // No action attribute: the browser posts to the current URL, which
            // is the controller's own route. Valid, and counted separately.
            $selfPosting++;
        } else {
            $target = rtrim(explode('<', $action[1])[0], '/');
            if ($target !== '') {
                $postTargets[$target] = true;
                if (!resolves($target, $routes['post'])) {
                    $deadForms[] = $path . ' -> ' . $target;
                }
            }
        }
        if (stripos(substr($window, 0, 700), 'csrf') === false) {
            $formsWithoutCsrf[] = $path . ' -> ' . ($action[1] ?? 'self');
        }
    }
}
ksort($postTargets);
$deadForms = array_values(array_unique($deadForms));
$formsWithoutCsrf = array_values(array_unique($formsWithoutCsrf));
check($postForms >= 300, $postForms . ' POST forms found (' . $selfPosting . ' post to their own route)');
check(count($postTargets) >= 95, count($postTargets) . ' distinct POST destinations found');
check($deadForms === [], 'Every POST form posts to a real POST route', implode('; ', $deadForms));
check($formsWithoutCsrf === [], 'Every POST form carries a CSRF field', implode('; ', $formsWithoutCsrf));

// --- Sidebar and quick actions -------------------------------------------
$functions = (string) file_get_contents($root . '/app/helpers/functions.php');
$start = strpos($functions, 'function navItems');
$end = $start === false ? false : strpos($functions, "\nfunction ", $start + 20);
$navBlock = $start === false ? '' : substr($functions, $start, (int) $end - $start);
preg_match_all("/'href'\s*=>\s*'([^']+)'/", $navBlock, $navMatches);
$navTargets = array_values(array_unique($navMatches[1]));
$deadNav = [];
foreach ($navTargets as $target) {
    if (!resolves($target, $routes['get'])) {
        $deadNav[] = $target;
    }
}
check(count($navTargets) >= 55, count($navTargets) . ' sidebar destinations found');
check($deadNav === [], 'Every sidebar destination resolves to a real GET route', implode(', ', $deadNav));

// --- Placeholder markers and dead anchors --------------------------------
$sources = [];
foreach (glob($root . '/app/controllers/*.php') ?: [] as $file) {
    $sources[$file] = (string) file_get_contents($file);
}
$sources = $sources + $views;
$sources[$root . '/lang/en.php'] = (string) file_get_contents($root . '/lang/en.php');

$markers = [];
foreach ($sources as $path => $source) {
    if (preg_match('/\b(TODO|FIXME|XXX)\b|lorem ipsum|coming soon|not implemented yet|placeholder text/i', $source, $match) === 1) {
        $markers[] = str_replace($root . '/', '', $path) . ' (' . $match[0] . ')';
    }
}
check($markers === [], 'No placeholder or unfinished markers in screens, controllers or copy', implode('; ', $markers));

$deadAnchors = [];
foreach ($views as $path => $source) {
    if (preg_match('/href="#"/', $source) === 1 || preg_match('/action="#"/', $source) === 1) {
        $deadAnchors[] = str_replace($root . '/', '', $path);
    }
}
check($deadAnchors === [], 'No control points at a dead "#" destination', implode('; ', $deadAnchors));

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
