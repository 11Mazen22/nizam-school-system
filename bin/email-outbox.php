<?php

declare(strict_types=1);

/**
 * Transactional e-mail queue drainer.
 *
 * Run from the Railway cron schedule (or Task Scheduler on a school server):
 *
 *     php bin/email-outbox.php [--limit=25]
 *
 * Prints one JSON line with counts only -- never a recipient, subject or
 * body. Exit code 0 even when some messages failed: the failure is recorded
 * in email_outbox and retried on the next run; only an unusable environment
 * exits non-zero so the scheduler surfaces it.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Mail\EmailDispatcher;
use App\Services\Mail\MailConfiguration;

$limit = 25;
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--limit=(\d+)$/', $argument, $matches) === 1) {
        $limit = (int) $matches[1];
    }
}

try {
    $configuration = MailConfiguration::fromEnvironment();
    $dispatcher = new EmailDispatcher();
    $result = $dispatcher->drain($limit);
    $result['transport'] = $configuration->isEnabled() ? 'resend' : 'not_configured';
    echo json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    echo json_encode([
        'error' => 'outbox drain failed',
        'category' => $e::class,
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(1);
}
