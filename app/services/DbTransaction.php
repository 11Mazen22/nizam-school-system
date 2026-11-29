<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use PDO;
use Throwable;

/**
 * Run a write atomically whether or not a transaction is already open.
 *
 * Services are also exercised from tests and batch jobs that own an outer
 * transaction; beginning a second one there is a fatal PDO error. When a
 * transaction is already open, this helper wraps the work in a savepoint
 * instead, so a failure undoes only this unit of work and leaves the caller's
 * transaction usable.
 */
final class DbTransaction
{
    private static int $depth = 0;

    public static function run(callable $work): mixed
    {
        $db = Database::connection();
        $own = !$db->inTransaction();

        if ($own) {
            $db->beginTransaction();
            try {
                $result = $work();
                $db->commit();
                return $result;
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
        }

        $savepoint = 'sp_' . (++self::$depth);
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $result = $work();
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            self::$depth--;
            return $result;
        } catch (Throwable $e) {
            $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            self::$depth--;
            throw $e;
        }
    }
}
