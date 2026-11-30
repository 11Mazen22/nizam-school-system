<?php

declare(strict_types=1);

/**
 * CI baseline: the operator accounts.
 *
 * The contract suites assume a school that has been set up: operator accounts
 * exist, the role templates are seeded, and the shipped official data has been
 * loaded. Migrations and seeds provide everything except the accounts, which a
 * real school creates through the setup wizard. This script creates the same
 * accounts headlessly so CI does not depend on whatever a developer machine
 * happens to contain.
 *
 * Two accounts are deliberate: several suites separate a requester from a
 * decider, and a single account cannot exercise that rule.
 *
 * CI only. It is idempotent and refuses to run against an unseeded database.
 */

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Database;

$pdo = Database::connection();

$accounts = [
    'ci-admin' => ['role' => 'admin', 'name' => 'CI Administrator'],
    'ci-operator' => ['role' => 'staff', 'name' => 'CI Operator'],
];

$insert = $pdo->prepare(
    'INSERT INTO users (username, password_hash, full_name, email, role_id, is_active)
     VALUES (:username, :hash, :name, :email, :role, 1)'
);

foreach ($accounts as $username => $account) {
    $roleId = (int) $pdo->query(
        'SELECT id FROM roles WHERE code = ' . $pdo->quote($account['role'])
    )->fetchColumn();
    if ($roleId <= 0) {
        fwrite(STDERR, "CI baseline: the {$account['role']} role template is missing; run the migrations and seeds first.\n");
        exit(1);
    }

    $exists = (int) $pdo->query(
        'SELECT COUNT(*) FROM users WHERE username = ' . $pdo->quote($username)
    )->fetchColumn();
    if ($exists > 0) {
        fwrite(STDOUT, "CI baseline: {$username} already exists.\n");
        continue;
    }

    $insert->execute([
        'username' => $username,
        'hash' => password_hash('Ci-Only-' . $username . '-Pass-1', PASSWORD_BCRYPT),
        'name' => $account['name'],
        'email' => $username . '@example.test',
        'role' => $roleId,
    ]);
    fwrite(STDOUT, "CI baseline: {$username} created (id " . $pdo->lastInsertId() . ").\n");
}
