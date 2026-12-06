<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Repositories\SchoolRepository;
use App\Services\Mail\EmailDispatcher;
use PDO;
use Throwable;

/**
 * Security notices for account changes made by the member themselves.
 *
 * Every method answers void and swallows delivery problems: a notice that
 * cannot be sent must never fail the action that already succeeded. The
 * message never contains a password, a recovery code or a reset link.
 */
final class AccountMailService
{
    public function __construct(
        private readonly ?PDO $db = null,
        private readonly ?EmailDispatcher $mail = null,
    ) {
    }

    public function passwordChanged(int $userId, ?string $locale = null): void
    {
        $this->notify($userId, 'password_changed', $locale, static fn (array $user, string $when): array => [
            'name' => $user['full_name'],
            'username' => $user['username'],
            'changed_at' => $when,
        ]);
    }

    public function recoveryCodesIssued(int $userId, int $count, ?string $locale = null): void
    {
        $this->notify($userId, 'recovery_codes_issued', $locale, static fn (array $user, string $when): array => [
            'name' => $user['full_name'],
            'username' => $user['username'],
            'count' => $count,
            'generated_at' => $when,
        ]);
    }

    /**
     * @param callable(array{email:string,full_name:string,username:string,school_id:?int}, string): array<string,mixed> $vars
     */
    private function notify(int $userId, string $type, ?string $locale, callable $vars): void
    {
        try {
            $row = $this->user($userId);
            if ($row === null || trim($row['email']) === '' || filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
                return;
            }

            $locale = ($locale ?? currentLocale()) === 'ar' ? 'ar' : 'en';
            $now = date('Y-m-d H:i:s');
            $payload = $vars($row, $now);
            $payload['school_name'] = $this->schoolName($locale);

            $this->mail()->sendTransactional(
                $row['school_id'],
                $row['email'],
                $type,
                $locale,
                $payload,
                $type . ':' . $userId . ':' . $now
            );
        } catch (Throwable $e) {
            error_log('[Nizam mail] ' . $type . ' notice skipped: ' . $e::class);
        }
    }

    /** @return array{email:string,full_name:string,username:string,school_id:?int}|null */
    private function user(int $userId): ?array
    {
        $stmt = $this->pdo()->prepare('SELECT email, full_name, username, school_id FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'email' => (string) ($row['email'] ?? ''),
            'full_name' => (string) ($row['full_name'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'school_id' => $row['school_id'] !== null ? (int) $row['school_id'] : null,
        ];
    }

    private function schoolName(string $locale): string
    {
        try {
            $school = (new SchoolRepository())->full();
            if ($school !== null) {
                $name = $locale === 'ar' ? ($school['name_ar'] ?? '') : ($school['name'] ?? '');
                if (is_string($name) && trim($name) !== '') {
                    return trim($name);
                }
            }
        } catch (Throwable) {
            // Branding only; NIZAM is a valid fallback.
        }

        return 'NIZAM';
    }

    private function mail(): EmailDispatcher
    {
        return $this->mail ?? new EmailDispatcher($this->db);
    }

    private function pdo(): PDO
    {
        return $this->db ?? Database::connection();
    }
}
