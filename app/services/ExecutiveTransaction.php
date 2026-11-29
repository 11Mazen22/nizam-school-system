<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Backwards-compatible name for DbTransaction, kept because the Executive
 * Office services (and their tests) refer to it. The implementation is now
 * the shared, module-neutral helper.
 */
final class ExecutiveTransaction
{
    public static function run(callable $work): mixed
    {
        return DbTransaction::run($work);
    }
}
