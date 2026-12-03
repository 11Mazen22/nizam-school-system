<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * The shared multi-school console is off unless the operator opts in.
 *
 * A single-school installation is the proven deployment. Provisioning and the
 * platform console must stay unreachable until NIZAM_MULTI_SCHOOL=1 marks a
 * deployment whose cross-tenant query audit is complete.
 */

putenv('NIZAM_MULTI_SCHOOL');
require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Services\PlatformService;
use App\Services\TenantContext;

$passed = 0;
$failed = 0;

function gateCheck(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

fwrite(STDOUT, "Platform feature gate\n");

gateCheck(TenantContext::multiSchoolEnabled() === false, 'Shared multi-school is disabled by default');

$refused = false;
try {
    (new PlatformService())->provision([], null);
} catch (RuntimeException $e) {
    $refused = str_contains($e->getMessage(), 'disabled');
}
gateCheck($refused, 'Provisioning refuses while the gate is closed');

putenv('NIZAM_MULTI_SCHOOL=1');
gateCheck(TenantContext::multiSchoolEnabled() === true, 'NIZAM_MULTI_SCHOOL=1 opens the gate');

putenv('NIZAM_MULTI_SCHOOL');
fwrite(STDOUT, "\n============================================================\n");
fwrite(STDOUT, ($failed === 0 ? 'PASS' : 'FAIL') . ": {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
