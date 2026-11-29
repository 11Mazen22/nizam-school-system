<?php

declare(strict_types=1);

/**
 * Issue a printed Recovery Card (an NZM-... key) from a trusted server shell.
 *
 *   php bin/issue-recovery-card.php                  Interactive chooser
 *   php bin/issue-recovery-card.php --list           List active accounts
 *   php bin/issue-recovery-card.php <username>       Select by username
 *   php bin/issue-recovery-card.php --id <user-id>   Select by account ID
 *   php bin/issue-recovery-card.php --id 4 --days 365
 *
 * This is the no-browser path to an NZM key. It performs exactly what the
 * Users screen does ("Issue recovery card"), so it is deliberately limited to
 * someone who already has shell access to the school server. The key is shown
 * once, written to this terminal only, and is never stored in plaintext.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Repositories\UserRepository;
use App\Services\AssistedRecoveryService;
use App\Services\RecoveryKeyService;
use App\Services\RecoverySettingsService;

/** Prevent stored names from emitting terminal control sequences. */
function cardTerminalText(string $value): string
{
    return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
}

/** @param list<array<string,mixed>> $users */
function cardListUsers(array $users): void
{
    if ($users === []) {
        fwrite(STDOUT, "No active accounts exist.\n");
        return;
    }

    fwrite(STDOUT, "Active accounts:\n");
    foreach ($users as $index => $user) {
        $number = $index + 1;
        fwrite(STDOUT, sprintf(
            "  [%d] %s -- %s (%s)\n      Username: %s  |  Account ID: %d\n",
            $number,
            cardTerminalText((string) $user['full_name']),
            cardTerminalText((string) ($user['role_code'] ?? '')),
            (int) $user['is_active'] === 1 ? 'active' : 'disabled',
            cardTerminalText((string) $user['username']),
            (int) $user['id']
        ));
    }
}

function cardIsInteractive(): bool
{
    if (function_exists('stream_isatty')) {
        return stream_isatty(STDIN);
    }
    if (function_exists('posix_isatty')) {
        return posix_isatty(STDIN);
    }
    return false;
}

/** @param list<array<string,mixed>> $users */
function cardChoose(array $users): ?int
{
    cardListUsers($users);
    if ($users === []) {
        return null;
    }

    fwrite(STDOUT, "\nSelect an account number (or press Enter to cancel): ");
    $answer = fgets(STDIN);
    if ($answer === false || trim($answer) === '') {
        return null;
    }

    $index = filter_var(trim($answer), FILTER_VALIDATE_INT);
    if ($index === false || $index < 1 || $index > count($users)) {
        fwrite(STDERR, "Invalid selection. Nothing was changed.\n");
        return null;
    }

    return (int) $users[$index - 1]['id'];
}

function cardPrintHelp(): void
{
    fwrite(STDOUT, "Issue a printed Recovery Card\n\n");
    fwrite(STDOUT, "Usage:\n");
    fwrite(STDOUT, "  php bin/issue-recovery-card.php                  Choose an account interactively\n");
    fwrite(STDOUT, "  php bin/issue-recovery-card.php --list           List active accounts\n");
    fwrite(STDOUT, "  php bin/issue-recovery-card.php <username>       Select by username\n");
    fwrite(STDOUT, "  php bin/issue-recovery-card.php --id <user-id>   Select by account ID\n");
    fwrite(STDOUT, "  php bin/issue-recovery-card.php --days <n>       Optional expiry in days\n");
}

try {
    if (!RecoveryKeyService::available()) {
        fwrite(STDERR, "Recovery cards are not enabled on this database.\n");
        fwrite(STDERR, "Apply database migration 065_recovery_system.sql first.\n");
        exit(1);
    }

    $args = array_values(array_slice($argv ?? [], 1));
    $first = $args[0] ?? '';

    if ($first === '--help' || $first === '-h') {
        cardPrintHelp();
        exit(0);
    }

    $days = null;
    $daysIndex = array_search('--days', $args, true);
    if ($daysIndex !== false) {
        $parsedDays = filter_var($args[$daysIndex + 1] ?? null, FILTER_VALIDATE_INT);
        if ($parsedDays === false || $parsedDays < 1) {
            fwrite(STDERR, "--days requires a positive number of days.\n");
            exit(1);
        }
        $days = (int) $parsedDays;
        unset($args[$daysIndex], $args[$daysIndex + 1]);
        $args = array_values($args);
        $first = $args[0] ?? '';
    }

    $allUsers = (new UserRepository())->all();
    $activeUsers = array_values(array_filter(
        $allUsers,
        static fn (array $user): bool => (int) $user['is_active'] === 1
    ));

    if ($first === '--list' || $first === '-l') {
        cardListUsers($activeUsers);
        exit($activeUsers === [] ? 1 : 0);
    }

    $targetId = null;
    if ($first === '--id') {
        $id = filter_var($args[1] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            fwrite(STDERR, "--id requires the numeric Account ID shown by --list.\n");
            exit(1);
        }
        $targetId = (int) $id;
    } elseif ($first !== '') {
        $user = (new UserRepository())->findByUsername($first);
        if ($user === null) {
            fwrite(STDERR, "No account has that username. Nothing was changed.\n\n");
            cardListUsers($activeUsers);
            exit(1);
        }
        $targetId = (int) $user['id'];
    } elseif (cardIsInteractive()) {
        $targetId = cardChoose($activeUsers);
        if ($targetId === null) {
            fwrite(STDOUT, "\nCancelled. Nothing was changed.\n");
            exit(0);
        }
    } else {
        cardListUsers($activeUsers);
        if ($activeUsers !== []) {
            fwrite(STDOUT, "\nRun interactively and choose a number, or use:\n");
            fwrite(STDOUT, "  php bin/issue-recovery-card.php --id <Account ID>\n");
        }
        exit($activeUsers === [] ? 1 : 0);
    }

    $users = new UserRepository();
    $user = $users->find($targetId);
    if ($user === null) {
        fwrite(STDERR, "That account no longer exists. Nothing was changed.\n");
        exit(1);
    }
    if ((int) $user['is_active'] !== 1) {
        fwrite(STDERR, "That account is disabled. Re-enable it first; nothing was changed.\n");
        exit(1);
    }

    if (cardIsInteractive()) {
        $existing = (new RecoveryKeyService())->statusForUser($targetId);
        if ($existing !== null) {
            fwrite(STDOUT, "This account already has an active card ({$existing['key_prefix']}).\n");
            fwrite(STDOUT, "Issuing a new one revokes it immediately.\n");
        }
        fwrite(STDOUT, 'Issue a new Recovery Card for ' . cardTerminalText((string) $user['full_name']) . '? [y/N]: ');
        $answer = strtolower(trim((string) fgets(STDIN)));
        if ($answer !== 'y' && $answer !== 'yes') {
            fwrite(STDOUT, "Cancelled. Nothing was changed.\n");
            exit(0);
        }
    }

    $issued = (new AssistedRecoveryService())->issueCard($targetId, null, $days);
    if ($issued['status'] !== 'ok') {
        fwrite(STDERR, "The card could not be issued. Confirm migration 065 is applied.\n");
        exit(1);
    }

    $siteCode = RecoverySettingsService::siteCode();
    $recoverUrl = RecoverySettingsService::recoverUrl();

    fwrite(STDOUT, "\n============================================================\n");
    fwrite(STDOUT, "RECOVERY CARD -- write this down, then close this window\n");
    fwrite(STDOUT, "============================================================\n");
    fwrite(STDOUT, 'Account:    ' . cardTerminalText((string) $user['full_name']) . "\n");
    fwrite(STDOUT, 'Username:   ' . cardTerminalText((string) $user['username']) . "\n");
    fwrite(STDOUT, "Key:        {$issued['key']}\n");
    fwrite(STDOUT, "Site code:  {$siteCode}\n");
    fwrite(STDOUT, "Recover at: {$recoverUrl}\n");
    if ($issued['expires_at'] !== null) {
        fwrite(STDOUT, "Expires:    {$issued['expires_at']}\n");
    }
    fwrite(STDOUT, "\nKeep the card in a safe place. Anyone holding it can change this\n");
    fwrite(STDOUT, "account's password. It is shown once and cannot be retrieved again.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "The card could not be issued. Confirm the database is running and all migrations are applied.\n");
    fwrite(STDERR, "Technical detail: {$e->getMessage()}\n");
    exit(1);
}
