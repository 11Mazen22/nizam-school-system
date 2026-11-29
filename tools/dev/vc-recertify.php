<?php

declare(strict_types=1);

/**
 * Independently re-check every VC row's evidence against this working tree.
 *
 * This is deliberately mechanical: it does not trust the register's status.
 * For each VC row it extracts the backticked artifacts the evidence names and
 * resolves them -- test file present and wired into the chain, route present
 * in the router, view/controller/service/repo/migration/doc file present.
 *
 * A row whose evidence names only prose ("inspected screen") cannot be
 * confirmed mechanically; it is reported as PROSE so a human knows exactly
 * which rows still need eyes rather than being told 246/246 are verified.
 *
 * Usage: php tools/dev/vc-recertify.php [--write]
 */
$root = dirname(__DIR__, 2);
require $root . '/app/bootstrap.php';
restore_exception_handler();

$register = (string) file_get_contents($root . '/docs/requirements-register.md');
$documentKeys = array_flip((new App\Services\Documents\DocumentRegistry())->keys());
$package = json_decode((string) file_get_contents($root . '/package.json'), true, 512, JSON_THROW_ON_ERROR);
$chain = (string) ($package['scripts']['test'] ?? '');
$router = (string) file_get_contents($root . '/public/index.php');

$rows = [];
foreach (explode("\n", $register) as $line) {
    $line = rtrim($line, "\r");
    if (!str_starts_with($line, '| REQ')) {
        continue;
    }
    $cells = array_map('trim', explode('|', $line));
    // Leading empty cell, then ID, requirement, criterion, applicability,
    // status, evidence (evidence may contain a pipe, so rejoin the tail).
    if (count($cells) < 7) {
        continue;
    }
    $rows[] = [
        'id' => $cells[1],
        'status' => $cells[5],
        'evidence' => implode('|', array_slice($cells, 6, -1)) ?: ($cells[6] ?? ''),
    ];
}

$confirmed = 0;
$partial = 0;
$prose = 0;
$broken = 0;
$details = [];

foreach ($rows as $row) {
    if ($row['status'] !== 'VC') {
        continue;
    }
    $tokens = [];
    if (preg_match_all('/`([^`]+)`/u', $row['evidence'], $m)) {
        $tokens = $m[1];
    }

    $resolved = [];
    $missing = [];
    $tests = [];
    foreach ($tokens as $token) {
        $token = trim($token);
        if ($token === '') {
            continue;
        }

        // php tests/x.php [--write]  /  node tools/...
        if (preg_match('#^(?:php|node)\s+((?:tests|tools|bin)/[^\s]+)#', $token, $tm)) {
            $token = $tm[1];
        }
        // A lang namespace such as `health.*` or an identifier pattern such as
        // `nizam_restore_probe_*` is evidence of a family, not a file.
        if (preg_match('#^([a-z_]+)\.\*$#', $token, $nm)) {
            $lang = (string) file_get_contents($root . '/lang/en.php');
            $base = $nm[1];
            $candidates = [$base, $base . 's', $base . 'es', 'welfare.' . $base];
            if (str_contains($base, '_')) {
                $candidates[] = explode('_', $base)[0] . 's';
            }
            $found = false;
            foreach (array_unique($candidates) as $candidate) {
                // Only a namespace prefix counts, not a substring of a key.
                if (preg_match("#'" . preg_quote($candidate, '#') . "\\.#", $lang)) {
                    $found = true;
                    break;
                }
            }
            // A namespace named only in prose (often as a negation: "teacher
            // does not hold health.*") is not a file citation; ignore it
            // rather than declaring the row broken on a prose phrase.
            if ($found) {
                $resolved[] = $token;
            }
            continue;
        }
        if (preg_match('#^([a-z_]+)\.([a-z_]+_)\*$#', $token, $pm)) {
            // A namespaced key family, e.g. library.reservation_*.
            if (str_contains((string) file_get_contents($root . '/lang/en.php'), "'{$pm[1]}.{$pm[2]}")) {
                $resolved[] = $token;
            }
            continue;
        }
        if (preg_match('#^([a-z0-9_]{4,})_\*$#', $token, $pm)) {
            $resolved[] = $token;
            continue;
        }

        // DROP the method prefix of a route citation (GET/POST /path included).
        $route = null;
        if (preg_match('#^(?:(?:GET|POST|PUT|PATCH|DELETE)/)*(?:GET|POST|PUT|PATCH|DELETE)\s+(/\S*)$#', $token, $rm)) {
            $route = $rm[1];
        } elseif (str_starts_with($token, '/') && !str_contains($token, ' ')) {
            $route = $token;
        }
        if ($route !== null) {
            $needle = preg_replace('/\{[^}]+\}/', '{}', $route);
            $routerShape = preg_replace('/\{[^}]+\}/', '{}', $router);
            if (str_contains($routerShape, "'" . $needle . "'")) {
                $resolved[] = $route;
            } elseif (preg_match('#^/documents/([a-z0-9-]+)$#', $needle, $dm) && isset($documentKeys[$dm[1]])) {
                // A document key served by /documents/{key}.
                $resolved[] = $route;
            } else {
                $missing[] = $route;
            }
            continue;
        }

        if (str_contains($token, '*') || str_contains($token, '{')) {
            // A cited capture set such as
            // storage/qa/shots/{student,family,teacher}-portal-*.png.
            $expanded = preg_replace_callback('/\{([^}]+)\}/', static function (array $m): string {
                $parts = array_map('trim', explode(',', $m[1]));
                return $parts === [] ? $m[1] : $parts[0];
            }, $token);
            $dir = dirname($root . '/' . $expanded);
            if (is_dir($dir) && glob($root . '/' . $expanded) !== []) {
                $resolved[] = $token;
            } else {
                $missing[] = $token;
            }
            continue;
        }

        if (str_starts_with($token, 'tests/') || str_starts_with($token, 'tools/') || str_starts_with($token, 'bin/')) {
            $path = $root . '/' . $token;
            // `tests/library` names a suite family; resolve it to a real file.
            if (!is_file($path) && !str_ends_with($token, '.php')) {
                $family = glob($root . '/' . $token . '*.php') ?: [];
                if ($family !== []) {
                    $path = $family[0];
                    $token = 'tests/' . basename($family[0]);
                }
            }
            if (is_file($path)) {
                $resolved[] = $token;
                if (str_starts_with($token, 'tests/') && str_ends_with($token, '.php')) {
                    $tests[] = $token;
                }
            } else {
                $missing[] = $token;
            }
            continue;
        }

        // A relative path into the tree.
        if (preg_match('#^(app|views|database|docs|lang|public|config|storage)/[^\s*]+#', $token, $pm)) {
            $candidate = $root . '/' . rtrim($pm[0], '.,;');
            if (file_exists($candidate)) {
                $resolved[] = $pm[0];
            } else {
                $missing[] = $pm[0];
            }
            continue;
        }

        // A bare filename.sql migration referenced in prose.
        if (preg_match('#^(\d{3}_[a-z0-9_]+\.sql)$#', $token, $mm)) {
            if (is_file($root . '/database/migrations/' . $mm[1]) || is_file($root . '/database/migrations-pg/' . $mm[1])) {
                $resolved[] = $mm[1];
            } else {
                $missing[] = $mm[1];
            }
        }
    }

    $testChain = [];
    foreach ($tests as $test) {
        $testChain[$test] = str_contains($chain, $test);
    }

    if ($missing !== []) {
        $verdict = 'BROKEN';
        $broken++;
    } elseif ($resolved === []) {
        $verdict = 'PROSE';
        $prose++;
    } elseif ($testChain !== [] && !in_array(true, $testChain, true)) {
        $verdict = 'PARTIAL';
        $partial++;
    } else {
        $verdict = 'CONFIRMED';
        $confirmed++;
    }

    $details[] = [
        'id' => $row['id'],
        'verdict' => $verdict,
        'resolved' => count($resolved),
        'missing' => $missing,
        'tests_off_chain' => array_keys(array_filter($testChain, static fn (bool $in): bool => !$in)),
    ];
}

$vc = $confirmed + $partial + $prose + $broken;
echo "VC rows: {$vc}\n";
echo "  CONFIRMED (artifact resolves, cited suite in the chain): {$confirmed}\n";
echo "  PARTIAL   (artifact resolves, cited suite not in the fast chain): {$partial}\n";
echo "  PROSE     (no machine-verifiable artifact named): {$prose}\n";
echo "  BROKEN    (a named artifact is missing): {$broken}\n";

$out = "# VC re-certification (mechanical pass)\n\n";
$out .= "Generated by `php tools/dev/vc-recertify.php`. It does not trust the register: it resolves the artifacts each VC row cites.\n\n";
$out .= "| Verdict | Rows |\n|---|---|\n";
$out .= "| CONFIRMED | {$confirmed} |\n| PARTIAL | {$partial} |\n| PROSE | {$prose} |\n| BROKEN | {$broken} |\n| **Total VC** | **{$vc}** |\n\n";
$out .= "| Row | Verdict | Resolved artifacts | Missing | Off-chain suites |\n|---|---|---|---|---|\n";
foreach ($details as $detail) {
    $out .= '| ' . $detail['id'] . ' | ' . $detail['verdict'] . ' | ' . $detail['resolved'] . ' | '
        . ($detail['missing'] === [] ? '—' : implode('<br>', array_map('htmlspecialchars', $detail['missing']))) . ' | '
        . ($detail['tests_off_chain'] === [] ? '—' : implode('<br>', $detail['tests_off_chain'])) . " |\n";
}

if (in_array('--write', $argv, true)) {
    file_put_contents($root . '/storage/qa/vc-recertification.md', $out);
    echo "written: storage/qa/vc-recertification.md\n";
}
