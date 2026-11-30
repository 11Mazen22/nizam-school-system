<?php

declare(strict_types=1);

namespace App\Services\Documents;

/**
 * Run a child process with a real, enforced deadline.
 *
 * Two Windows behaviours make the obvious implementation wrong:
 *
 *  - a pipe stream is not reliably made non-blocking, so reading it can wait
 *    for EOF and the deadline is only checked after the child has finished;
 *  - `proc_terminate()` kills only the direct child, while Chromium processes
 *    started by Playwright keep running and keep the pipe open, so
 *    `proc_close()` waits for them.
 *
 * Output is therefore redirected to files (never a pipe), the parent only
 * polls `proc_get_status()`, and a timeout takes the whole process tree down
 * with `taskkill /T` before closing the handle.
 */
final class ProcessRunner
{
    /**
     * @param list<string> $arguments argv style: the first element is the program
     * @return array{code:int,stdout:string,stderr:string,timed_out:bool}
     */
    public static function run(array $arguments, string $cwd, float $timeout): array
    {
        if ($arguments === []) {
            throw new \InvalidArgumentException('process_arguments_required');
        }

        $command = array_values(array_map(
            static fn (string $argument): string => (string) $argument,
            $arguments
        ));

        $base = tempnam(sys_get_temp_dir(), 'nizam-proc-');
        if ($base === false) {
            throw new \RuntimeException('process_workspace_unavailable');
        }
        @unlink($base);
        $stdoutPath = $base . '-out.log';
        $stderrPath = $base . '-err.log';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $stdoutPath, 'w'],
            2 => ['file', $stderrPath, 'w'],
        ];

        // Array form: no shell re-parsing, so an argument containing spaces or
        // quotes reaches the child exactly as written, and the reported pid is
        // the real child rather than the shell that wraps it.
        $process = @proc_open($command, $descriptors, $pipes, $cwd);
        if (!is_resource($process)) {
            @unlink($stdoutPath);
            @unlink($stderrPath);
            throw new \RuntimeException('process_unavailable');
        }

        fclose($pipes[0]);

        $deadline = microtime(true) + max(0.1, $timeout);
        $timedOut = false;
        $observedExitCode = -1;

        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                // PHP before 8.3 reports a child's exit code only on the first
                // proc_get_status() call after it exits, and proc_close() then
                // returns -1 because the child has already been reaped. Windows
                // caches the handle's code, so the loss only appeared on the
                // PHP 8.2 Linux CI job: a successful Chromium render printed
                // its ok:true payload and was still treated as a failure.
                $observedExitCode = (int) ($status['exitcode'] ?? -1);
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                self::terminateTree($process);
                break;
            }
            usleep(25_000);
        }

        $code = proc_close($process);
        if ($code === -1 && !$timedOut && $observedExitCode >= 0) {
            $code = $observedExitCode;
        }
        $stdout = is_file($stdoutPath) ? (string) file_get_contents($stdoutPath) : '';
        $stderr = is_file($stderrPath) ? (string) file_get_contents($stderrPath) : '';
        @unlink($stdoutPath);
        @unlink($stderrPath);

        return [
            'code' => $timedOut ? -1 : $code,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'timed_out' => $timedOut,
        ];
    }

    /**
     * @param resource $process
     */
    private static function terminateTree($process): void
    {
        $status = proc_get_status($process);
        $pid = (int) ($status['pid'] ?? 0);

        if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
            // /T = the process and every descendant; /F = no prompt.
            @exec('taskkill /F /T /PID ' . $pid . ' 2>NUL');
        }

        @proc_terminate($process, 9);
    }
}
