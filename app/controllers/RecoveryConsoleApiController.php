<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Request;
use App\Response;
use App\Services\AssistedRecoveryService;
use App\Services\RecoveryConsoleTokenService;
use App\Services\RecoverySettingsService;
use Throwable;

/**
 * Optional API mode for the portable Recovery Console.
 *
 * The console normally talks to the database directly, because it has to work
 * when the web application is broken. On a hosted installation the database
 * may not be reachable from the manager's machine, so the console can instead
 * ask this endpoint to perform the same three emergency actions.
 *
 * Authentication is a 160-bit bearer code issued from Settings and stored as
 * a digest + bcrypt hash. There is no session and no CSRF token: the endpoint
 * is stateless by design, and a browser form cannot forge the JSON body.
 */
final class RecoveryConsoleApiController extends Controller
{
    private const THROTTLE_SENTINEL = 'recovery-console:*';
    private const MAX_FAILURES = 10;
    private const WINDOW_MINUTES = 15;
    private const MAX_BODY_BYTES = 8192;

    public function handle(Request $request): void
    {
        Response::noStore();
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');

        $ip = $request->ip();
        $attempts = new LoginAttemptRepository();

        try {
            if ($attempts->recentFailedCountForUsernameAndIp(self::THROTTLE_SENTINEL, $ip, self::WINDOW_MINUTES) >= self::MAX_FAILURES) {
                $this->fail('throttled', 429);
                return;
            }
        } catch (Throwable) {
            // Throttle storage is part of the same database; if it is down the
            // token check below fails closed as well.
        }

        $body = $this->body();
        $token = is_string($body['token'] ?? null) ? (string) $body['token'] : '';
        $action = is_string($body['action'] ?? null) ? (string) $body['action'] : '';

        if (!RecoveryConsoleTokenService::verify($token)) {
            try {
                $attempts->record(self::THROTTLE_SENTINEL, $ip, false);
            } catch (Throwable) {
                // Ignore.
            }
            $this->fail('unauthorized', 401);
            return;
        }

        try {
            $attempts->record(self::THROTTLE_SENTINEL, $ip, true);
        } catch (Throwable) {
            // Ignore.
        }

        try {
            match ($action) {
                'site' => $this->site(),
                'admins' => $this->admins(),
                'lookup' => $this->lookup($body),
                'reset' => $this->reset($body),
                'unlock' => $this->unlock($body),
                default => $this->fail('unknown_action', 400),
            };
        } catch (Throwable) {
            $this->fail('storage_error', 503);
        }
    }

    private function site(): void
    {
        $this->ok([
            'site_code' => RecoverySettingsService::siteCode(),
            'recover_url' => RecoverySettingsService::recoverUrl(),
        ]);
    }

    private function admins(): void
    {
        $rows = (new UserRepository())->all();
        $admins = [];
        foreach ($rows as $row) {
            if (($row['role_code'] ?? '') === 'admin' && (int) $row['is_active'] === 1) {
                $admins[] = [
                    'id' => (int) $row['id'],
                    'username' => (string) $row['username'],
                    'full_name' => (string) $row['full_name'],
                ];
            }
        }
        $this->ok(['admins' => $admins]);
    }

    /** @param array<string,mixed> $body */
    private function lookup(array $body): void
    {
        $username = trim((string) ($body['username'] ?? ''));
        if ($username === '') {
            $this->fail('username_required', 400);
            return;
        }

        $user = (new UserRepository())->findByUsername($username);
        if ($user === null) {
            $this->fail('not_found', 404);
            return;
        }

        $this->ok(['user' => $this->publicUser($user)]);
    }

    /** @param array<string,mixed> $body */
    private function reset(array $body): void
    {
        $userId = (int) ($body['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->fail('user_required', 400);
            return;
        }

        $result = (new AssistedRecoveryService())->issueCode(
            $userId,
            null,
            \App\Services\AccountActivationService::PURPOSE_RECOVERY
        );
        if ($result['status'] !== 'ok') {
            $this->fail($result['status'], $result['status'] === 'inactive' ? 409 : 404);
            return;
        }

        $this->ok([
            'user' => [
                'id' => $result['user_id'],
                'username' => $result['username'],
                'full_name' => $result['full_name'],
            ],
            'code' => $result['code'],
            'expires_at' => $result['expires_at'],
        ]);
    }

    /** @param array<string,mixed> $body */
    private function unlock(array $body): void
    {
        $userId = (int) ($body['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->fail('user_required', 400);
            return;
        }

        $users = new UserRepository();
        if ($users->find($userId) === null) {
            $this->fail('not_found', 404);
            return;
        }
        $users->unlock($userId);
        $this->ok(['unlocked' => true]);
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string,mixed> $row */
    private function publicUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'full_name' => (string) $row['full_name'],
            'role' => (string) ($row['role_code'] ?? ''),
            'is_active' => (int) $row['is_active'] === 1,
            'locked_until' => $row['locked_until'] ?? null,
            'must_change_password' => dbBool($row['must_change_password'] ?? false),
        ];
    }

    /** @param array<string,mixed> $payload */
    private function ok(array $payload): void
    {
        http_response_code(200);
        echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE);
    }

    private function fail(string $error, int $status): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $error]);
    }
}
