<?php

declare(strict_types=1);

/**
 * Nizam -- live PostgreSQL schema gate.
 *
 * packaging-online/entrypoint.sh runs this after migrations and before Apache
 * starts. It answers a stricter question than "did the migration runner exit
 * zero?": does the database actually contain every migration the release
 * shipped, every table and required column those migrations define, the RLS
 * policy and runtime grants for the new modules, and the reference rows a
 * working school needs?
 *
 * The contract lives in database/migrations-pg/manifest.json. A missing
 * migration, table, column, policy, grant or band is a named FATAL line, never
 * a smaller count that still looks healthy.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\SchemaContractService;

$root = dirname(__DIR__);

try {
    $pdo = Database::connection();
    $manifest = SchemaContractService::loadManifest($root);
    $errors = SchemaContractService::liveErrors($pdo, $root);
    if ($errors !== []) {
        fwrite(STDERR, "FATAL: PostgreSQL schema contract failed:\n");
        foreach ($errors as $error) {
            fwrite(STDERR, "  - {$error}\n");
        }
        exit(1);
    }

    fwrite(STDOUT, sprintf(
        "Schema contract verified: %d migrations, %d required tables, %d seed files, standard grading bands present.\n",
        count((array) $manifest['migrations']),
        count((array) $manifest['required_tables']),
        count((array) $manifest['seeds'])
    ));
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, 'FATAL: could not verify the PostgreSQL schema contract: ' . $error->getMessage() . "\n");
    exit(1);
}
