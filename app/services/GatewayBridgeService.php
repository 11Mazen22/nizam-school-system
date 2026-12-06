<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Nizam -- the school-local edge gateway's bridge to the cloud.
 *
 * Runs on the LOCAL installation (same codebase, same schema, its own
 * database). The link lives in config/gateway.php -- never in the database,
 * never in git: it holds the bearer token minted once by `database/gateway.php
 * provision` against the cloud.
 *
 * One pass (syncOnce) does three things, in order:
 *   1. reference -- refresh identity/reference tables (school, roles,
 *      permissions, users' auth fields, years, grades, device registrations)
 *      so local authentication and FK targets stay current. Cloud password
 *      resets arrive here as session_epoch bumps and kill local leases.
 *   2. pull -- replicate the cloud change log into the local tables, full
 *      current rows, advancing sync_gateway_state.cloud_seq. Local capture
 *      triggers (migration 121) re-log every applied write, so LAN devices
 *      pull from the gateway's OWN change log with the same engine.
 *   3. relay -- forward locally queued operations to the cloud, attributed to
 *      their original owners, and reconcile: the cloud verdict replaces the
 *      provisional local one, and any local row the cloud refused is undone
 *      or overwritten with the authoritative cloud row. The gateway is never
 *      a second source of official data.
 *
 * Offline, the bridge simply fails to reach the cloud and the local doors
 * keep serving the LAN from the replica. Nothing here grants permissions:
 * local acceptance uses the replicated CURRENT permissions, and the cloud
 * re-judges every relayed operation against its own.
 */
final class GatewayBridgeService
{
    private const BATCH = 200;
    private const RELAY_BATCH = 100;
    private const REFERENCE_EVERY = 900; // seconds

    private PDO $db;
    /** @var array<string,mixed> */
    private array $link;
    /** @var array<string,string[]> */
    private array $columnCache = [];

    /** @return array<string,mixed>|null */
    public static function link(): ?array
    {
        $path = dataPath() . '/config/gateway.php';
        if (!is_file($path)) {
            return null;
        }
        $link = require $path;
        if (!is_array($link) || empty($link['enabled'])
            || empty($link['cloud_url']) || empty($link['token']) || empty($link['device_uid'])
        ) {
            return null;
        }
        return $link;
    }

    public static function enabled(): bool
    {
        return self::link() !== null;
    }

    public function __construct()
    {
        $link = self::link();
        if ($link === null) {
            throw new RuntimeException('gateway_not_linked');
        }
        $this->link = $link;
        $this->db = Database::connection();
        $this->ensureStateRow();
    }

    /**
     * One full pass. Returns a summary; network failures are reported, not
     * fatal -- the next pass retries from the same cursors.
     *
     * @return array<string,mixed>
     */
    public function syncOnce(bool $forceReference = false): array
    {
        $summary = ['reference' => false, 'pulled' => 0, 'relayed' => 0, 'cloud_seq' => 0, 'error' => null];
        try {
            $state = $this->state();
            $referenceDue = $forceReference
                || $state['last_reference_at'] === null
                || strtotime((string) $state['last_reference_at']) <= time() - self::REFERENCE_EVERY;
            if ($referenceDue) {
                $this->refreshReference();
                $summary['reference'] = true;
            }
            $summary['pulled'] = $this->pullPass();
            $summary['relayed'] = $this->relayPass();
            $summary['cloud_seq'] = (int) $this->state()['cloud_seq'];
            $this->markError(null);
        } catch (RuntimeException $e) {
            $summary['error'] = $e->getMessage();
            $this->markError($e->getMessage());
        }
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $this->fixSequences();
        }
        return $summary;
    }

    // ---------------------------------------------------------------- cloud

    /**
     * @param array<string,mixed> $options
     * @return array{0:int, 1:?array<string,mixed>}
     */
    private function cloud(string $method, string $path, array $options = []): array
    {
        $url = rtrim((string) $this->link['cloud_url'], '/') . $path;
        $ch = curl_init($url);
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->link['token']];
        if (isset($options['json'])) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($options['json'], JSON_UNESCAPED_UNICODE));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($body === false) {
            return [0, null];
        }
        $decoded = json_decode((string) $body, true);
        return [$status, is_array($decoded) ? $decoded : null];
    }

    /** @return array<string,mixed> */
    private function requireOk(string $method, string $path, array $options = []): array
    {
        [$status, $body] = $this->cloud($method, $path, $options);
        if ($status === 0) {
            throw new RuntimeException('cloud_unreachable');
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('cloud_auth_failed:' . ($body['error'] ?? $status));
        }
        if ($status !== 200 || empty($body['ok'])) {
            throw new RuntimeException('cloud_error:' . ($body['error'] ?? $status));
        }
        return $body;
    }

    // ------------------------------------------------------------ reference

    private function refreshReference(): void
    {
        $ref = $this->requireOk('GET', '/api/v1/sync/reference');
        $schoolId = (int) $this->link['school_id'];

        $this->db->beginTransaction();
        try {
            if (!empty($ref['school'])) {
                $this->upsertRow('schools', $ref['school']);
            }
            $this->alignIdentity($ref['roles'] ?? [], $ref['permissions'] ?? []);
            foreach (['roles', 'permissions'] as $table) {
                foreach ($ref[$table] ?? [] as $row) {
                    $this->upsertRow($table, $row);
                }
            }
            // Pure join table: replace wholesale inside the transaction.
            $this->db->exec('DELETE FROM role_permissions');
            foreach ($ref['role_permissions'] ?? [] as $pair) {
                $this->upsertRow('role_permissions', $pair);
            }
            $userIds = [];
            foreach ($ref['users'] ?? [] as $row) {
                $this->upsertRow('users', $row);
                $userIds[] = (int) $row['id'];
            }
            if ($userIds !== []) {
                // Members removed in the cloud lose local access; their rows
                // stay for history and FK integrity.
                $placeholders = implode(',', array_fill(0, count($userIds), '?'));
                $stmt = $this->db->prepare(
                    "UPDATE users SET is_active = 0 WHERE school_id = ? AND id NOT IN ($placeholders)"
                );
                $stmt->execute(array_merge([$schoolId], $userIds));
            }
            // FK-safe order: years/grades before terms/exams, buildings and
            // floors before rooms, users before announcement_templates.
            foreach (['buildings', 'floors', 'rooms', 'academic_years', 'grades',
                      'academic_terms', 'exams', 'announcement_templates'] as $table) {
                foreach ($ref[$table] ?? [] as $row) {
                    $this->upsertRow($table, $row);
                }
            }
            foreach ($ref['sync_devices'] ?? [] as $row) {
                $this->upsertDevice($row);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw new RuntimeException('reference_apply_failed:' . $e->getMessage());
        }
        $this->db->prepare('UPDATE sync_gateway_state SET last_reference_at = CURRENT_TIMESTAMP WHERE id = 1')->execute();
    }

    /**
     * Migrations seed roles/permissions with their own ids; the cloud's ids
     * are the ones users.role_id and role_permissions reference. When the id
     * sets diverge, the seeded vocabulary is replaced wholesale by the
     * cloud's. Safe because the gateway never provisions members locally --
     * every users row is itself a cloud replica with cloud role ids.
     *
     * @param array<int,array<string,mixed>> $cloudRoles
     * @param array<int,array<string,mixed>> $cloudPermissions
     */
    private function alignIdentity(array $cloudRoles, array $cloudPermissions): void
    {
        $diverged = false;
        foreach (['roles' => $cloudRoles, 'permissions' => $cloudPermissions] as $table => $cloudRows) {
            $local = [];
            foreach ($this->db->query("SELECT id, code FROM $table") as $row) {
                $local[(int) $row['id']] = (string) $row['code'];
            }
            foreach ($cloudRows as $row) {
                if (($local[(int) $row['id']] ?? null) !== (string) $row['code']) {
                    $diverged = true;
                    break 2;
                }
            }
        }
        if (!$diverged) {
            return;
        }
        $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            try {
                $this->db->exec('SET session_replication_role = replica');
            } catch (PDOException) {
                // Non-superuser: plain deletes still work while no local
                // rows reference the vocabulary (the bootstrap case).
            }
        } else {
            $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        }
        $this->db->exec('DELETE FROM role_permissions');
        $this->db->exec('DELETE FROM roles');
        $this->db->exec('DELETE FROM permissions');
        foreach ($cloudRoles as $row) {
            $this->upsertRow('roles', $row);
        }
        foreach ($cloudPermissions as $row) {
            $this->upsertRow('permissions', $row);
        }
        if ($driver === 'pgsql') {
            try {
                $this->db->exec('SET session_replication_role = DEFAULT');
            } catch (PDOException) {
            }
        } else {
            $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * Device rows match on (user_id, device_uid) first: a device that
     * registered locally while offline keeps its local id (operations
     * reference it) while adopting the cloud's lease/revocation state.
     *
     * @param array<string,mixed> $row
     */
    private function upsertDevice(array $row): void
    {
        $stmt = $this->db->prepare('SELECT id FROM sync_devices WHERE user_id = :user AND device_uid = :uid');
        $stmt->execute(['user' => (int) $row['user_id'], 'uid' => $row['device_uid']]);
        $localId = $stmt->fetchColumn();
        if ($localId !== false && (int) $localId !== (int) $row['id']) {
            $row['id'] = (int) $localId;
        }
        $this->upsertRow('sync_devices', $row);
    }

    // ----------------------------------------------------------------- pull

    private function pullPass(): int
    {
        $applied = 0;
        while (true) {
            $state = $this->state();
            $body = $this->requireOk(
                'GET',
                '/api/v1/sync/pull?mode=full&since=' . (int) $state['cloud_seq'] . '&limit=' . self::BATCH
            );
            $changes = $body['changes'] ?? [];
            $deferred = [];
            foreach ($changes as $change) {
                try {
                    $this->applyChangeWithRetry($change);
                    $applied++;
                } catch (RuntimeException $e) {
                    // Self-referencing FKs (e.g. previous_enrollment_id) can
                    // point at a row later in the same batch; retry once the
                    // whole batch has landed.
                    $deferred[] = $change;
                }
            }
            foreach ($deferred as $change) {
                $this->applyChangeWithRetry($change);
                $applied++;
            }
            $scanned = (int) ($body['scanned_through'] ?? $state['cloud_seq']);
            $this->db->prepare(
                'UPDATE sync_gateway_state SET cloud_seq = :seq, last_pull_at = CURRENT_TIMESTAMP WHERE id = 1'
            )->execute(['seq' => $scanned]);
            if (empty($body['has_more'])) {
                break;
            }
        }
        return $applied;
    }

    /** @param array<string,mixed> $change */
    private function applyChangeWithRetry(array $change): void
    {
        try {
            $this->applyChange($change);
        } catch (PDOException $e) {
            // A write may reference a member/reference row created in the
            // cloud since the last reference pass. Refresh once and retry;
            // anything else is a real failure and stops the pass.
            $this->refreshReference();
            try {
                $this->applyChange($change);
            } catch (PDOException $retry) {
                throw new RuntimeException(
                    'pull_apply_failed:' . $change['entity_type'] . ':' . $change['entity_id'] . ':' . $retry->getMessage()
                );
            }
        }
    }

    /** @param array<string,mixed> $change */
    private function applyChange(array $change): void
    {
        $type = (string) $change['entity_type'];
        if (!in_array($type, SyncGatewayService::REPLICATED_ENTITIES, true)) {
            return;
        }
        $payload = is_array($change['payload'] ?? null) ? $change['payload'] : [];
        if (($change['op'] ?? '') === 'delete') {
            $this->deleteRow($type, (int) ($payload['id'] ?? $change['entity_id']));
            return;
        }
        $this->upsertRow($type, $payload);
    }

    // ---------------------------------------------------------------- relay

    private function relayPass(): int
    {
        $relayed = 0;
        $seen = [];
        while (true) {
            // Conflicted/pending operations re-relay every pass: the cloud
            // answers replays from its ledger, so an administrator's later
            // resolution propagates back here without a new door.
            $rows = $this->db->query(
                "SELECT * FROM sync_operations WHERE relayed_at IS NULL OR status IN ('conflicted','pending_review') ORDER BY id LIMIT " . self::RELAY_BATCH
            )->fetchAll();
            $rows = array_values(array_filter($rows, static function ($row) use (&$seen) {
                return !isset($seen[(string) $row['operation_id']]);
            }));
            if ($rows === []) {
                break;
            }
            $operations = [];
            foreach ($rows as $row) {
                $operations[] = [
                    'operation_id' => $row['operation_id'],
                    'user_id' => (int) $row['user_id'],
                    'action' => $row['action'],
                    'payload' => json_decode((string) $row['payload'], true) ?: [],
                    'base_version' => $row['base_version'],
                ];
            }
            $body = $this->requireOk('POST', '/api/v1/sync/relay', ['json' => ['operations' => $operations]]);
            $verdicts = [];
            foreach ($body['results'] ?? [] as $verdict) {
                $verdicts[(string) $verdict['operation_id']] = $verdict;
            }
            foreach ($rows as $row) {
                $seen[(string) $row['operation_id']] = true;
                $verdict = $verdicts[(string) $row['operation_id']] ?? null;
                if ($verdict === null) {
                    continue;
                }
                $this->reconcile($row, $verdict);
                $this->db->prepare(
                    'UPDATE sync_operations SET status = :status, result = :result, conflict = :conflict,
                            relayed_at = CURRENT_TIMESTAMP WHERE operation_id = :op'
                )->execute([
                    'status' => (string) $verdict['status'],
                    'result' => isset($verdict['result']) ? json_encode($verdict['result'], JSON_UNESCAPED_UNICODE) : null,
                    'conflict' => isset($verdict['conflict']) ? json_encode($verdict['conflict'], JSON_UNESCAPED_UNICODE) : null,
                    'op' => $row['operation_id'],
                ]);
                $relayed++;
            }
        }
        if ($relayed > 0) {
            $this->db->prepare('UPDATE sync_gateway_state SET last_relay_at = CURRENT_TIMESTAMP WHERE id = 1')->execute();
        }
        return $relayed;
    }

    /**
     * The cloud verdict is authoritative. Where it differs from the
     * provisional local outcome, the local row is undone or replaced with
     * the cloud's current row -- a refused write never survives as official
     * local data.
     *
     * @param array<string,mixed> $localOp
     * @param array<string,mixed> $verdict
     */
    private function reconcile(array $localOp, array $verdict): void
    {
        $type = (string) $localOp['entity_type'];
        if (!in_array($type, SyncGatewayService::REPLICATED_ENTITIES, true)) {
            return;
        }
        $cloudStatus = (string) $verdict['status'];
        $localStatus = (string) $localOp['status'];
        $localId = $localOp['entity_id'] !== null ? (int) $localOp['entity_id'] : null;
        $payload = json_decode((string) $localOp['payload'], true) ?: [];

        if ($cloudStatus === 'accepted') {
            $cloudId = isset($verdict['result']['entity_id']) ? (int) $verdict['result']['entity_id'] : null;
            if ($cloudId === null) {
                return;
            }
            [$status, $body] = $this->cloud('GET', '/api/v1/sync/entity?type=' . urlencode($type) . '&id=' . $cloudId);
            $cloudRow = ($status === 200 && !empty($body['ok'])) ? ($body['entity'] ?? null) : null;
            if (!is_array($cloudRow)) {
                return; // deleted in the cloud since; the next pull tombstones it
            }
            if ($type === 'attendance_records') {
                // Natural key (student_id, record_date) merges the rows even
                // when the provisional local id differs from the cloud id.
                $this->upsertRow($type, $cloudRow);
                return;
            }
            if ($localId !== null && $localId !== $cloudId) {
                $this->deleteRow($type, $localId);
            }
            $this->upsertRow($type, $cloudRow);
            return;
        }

        if ($localStatus === 'accepted') {
            $this->undoLocal($type, (string) $localOp['action'], $localId, $payload);
        }
        if ($cloudStatus === 'conflicted') {
            $server = $verdict['conflict']['server'] ?? null;
            if (is_array($server) && isset($server['id'])) {
                try {
                    $this->upsertRow($type, $server);
                } catch (PDOException) {
                    // Partial conflict subsets may lack required columns for
                    // a fresh insert; the next pull carries the full row.
                }
            }
        }
    }

    /** @param array<string,mixed> $payload */
    private function undoLocal(string $type, string $action, ?int $localId, array $payload): void
    {
        if ($type === 'attendance_records') {
            $this->db->prepare('DELETE FROM attendance_records WHERE student_id = :student AND record_date = :date')
                ->execute(['student' => (int) ($payload['student_id'] ?? 0), 'date' => (string) ($payload['record_date'] ?? '')]);
            return;
        }
        if ($localId === null) {
            return;
        }
        if ($action === 'announcement.update') {
            // The row pre-existed in the cloud; the refused edit is undone by
            // restoring the cloud's current row, not by deleting the record.
            [$status, $body] = $this->cloud('GET', '/api/v1/sync/entity?type=' . urlencode($type) . '&id=' . $localId);
            $cloudRow = ($status === 200 && !empty($body['ok'])) ? ($body['entity'] ?? null) : null;
            if (is_array($cloudRow)) {
                $this->upsertRow($type, $cloudRow);
                return;
            }
        }
        $this->deleteRow($type, $localId);
    }

    // -------------------------------------------------------------- storage

    /**
     * Upsert by primary key (attendance also merges on its natural unique
     * key). Only columns present in BOTH the payload and the local table
     * travel, so schema drift surfaces as a skipped column, not a crash.
     *
     * @param array<string,mixed> $row
     */
    private function upsertRow(string $table, array $row): void
    {
        $columns = $this->columns($table);
        $fields = array_values(array_intersect(array_keys($row), $columns));
        if ($fields === [] || ($table !== 'role_permissions' && !isset($row['id']))) {
            return;
        }
        $placeholders = implode(',', array_map(static fn ($f) => ':' . $f, $fields));
        $updates = [];
        foreach ($fields as $field) {
            if ($field !== 'id' && $field !== 'role_id' && $field !== 'permission_id') {
                $updates[] = "$field = VALUES($field)";
            }
        }
        $sql = "INSERT INTO $table (" . implode(',', $fields) . ") VALUES ($placeholders)";
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $conflict = in_array($table, ['role_permissions'], true) ? '(role_id, permission_id)' : '(id)';
            $sets = [];
            foreach ($fields as $field) {
                if ($field !== 'id' && $field !== 'role_id' && $field !== 'permission_id') {
                    $sets[] = "$field = EXCLUDED.$field";
                }
            }
            $sql .= " ON CONFLICT $conflict DO " . ($sets === [] ? 'NOTHING' : 'UPDATE SET ' . implode(',', $sets));
        } else {
            $noOp = $table === 'role_permissions' ? 'role_id = role_id' : 'id = id';
            $sql .= ' ON DUPLICATE KEY UPDATE ' . ($updates === [] ? $noOp : implode(',', $updates));
        }
        $params = [];
        foreach ($fields as $field) {
            $value = $row[$field];
            $params[$field] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
        }
        $this->db->prepare($sql)->execute($params);
    }

    private function deleteRow(string $table, int $id): void
    {
        $this->db->prepare("DELETE FROM $table WHERE id = :id")->execute(['id' => $id]);
    }

    /** @return string[] */
    private function columns(string $table): array
    {
        if (isset($this->columnCache[$table])) {
            return $this->columnCache[$table];
        }
        $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $schema = $driver === 'pgsql' ? 'current_schema()' : 'DATABASE()';
        $stmt = $this->db->prepare(
            "SELECT column_name FROM information_schema.columns
             WHERE table_name = :table AND table_schema = $schema AND is_generated = 'NEVER'"
        );
        $stmt->execute(['table' => $table]);
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $this->columnCache[$table] = $columns;
        return $columns;
    }

    /** Explicit-id inserts do not advance PostgreSQL sequences; realign them. */
    private function fixSequences(): void
    {
        $tables = array_merge(
            SyncGatewayService::REPLICATED_ENTITIES,
            ['schools', 'roles', 'permissions', 'users', 'academic_years', 'grades', 'sync_devices', 'sync_operations',
             'buildings', 'floors', 'rooms', 'academic_terms', 'exams', 'announcement_templates']
        );
        foreach ($tables as $table) {
            $seq = $this->db->query("SELECT pg_get_serial_sequence('$table', 'id')")->fetchColumn();
            if ($seq === false || $seq === null) {
                continue;
            }
            $max = (int) $this->db->query("SELECT COALESCE(MAX(id), 0) FROM $table")->fetchColumn();
            if ($max > 0) {
                $this->db->exec("SELECT setval('$seq', $max, true)");
            }
        }
    }

    // ---------------------------------------------------------------- state

    private function ensureStateRow(): void
    {
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $this->db->exec('INSERT INTO sync_gateway_state (id) VALUES (1) ON CONFLICT (id) DO NOTHING');
        } else {
            $this->db->exec('INSERT IGNORE INTO sync_gateway_state (id) VALUES (1)');
        }
    }

    /** @return array<string,mixed> */
    public function state(): array
    {
        $row = $this->db->query('SELECT * FROM sync_gateway_state WHERE id = 1')->fetch();
        return $row ?: ['cloud_seq' => 0, 'last_pull_at' => null, 'last_reference_at' => null, 'last_relay_at' => null, 'last_error' => null];
    }

    private function markError(?string $error): void
    {
        $this->db->prepare('UPDATE sync_gateway_state SET last_error = :error WHERE id = 1')
            ->execute(['error' => $error !== null ? mb_substr($error, 0, 500) : null]);
    }
}