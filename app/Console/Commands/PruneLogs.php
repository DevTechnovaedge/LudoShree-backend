<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Safety net for the size-capped log channel: catches files written by code
 * that logs outside it, and drops rotated copies past the keep limit. Also
 * used once on deploy to clear oversized logs left by the old unbounded setup.
 */
class PruneLogs extends Command
{
    protected $signature = 'logs:prune {--clear-oversized : Delete log files already far over the size limit}';

    protected $description = 'Keep storage/logs within the size limit';

    private const OVERSIZED_FACTOR = 4;

    public function handle(): int
    {
        $dir = storage_path('logs');
        $maxBytes = (int) env('LOG_MAX_BYTES', 20 * 1024 * 1024);
        $keep = (int) env('LOG_KEEP_FILES', 5);

        foreach (glob($dir.'/*.log.*') ?: [] as $rotated) {
            if (preg_match('/\.(\d+)$/', $rotated, $m) && (int) $m[1] > $keep) {
                @unlink($rotated);
                $this->line('removed '.basename($rotated));
            }
        }

        if (! $this->option('clear-oversized')) {
            return self::SUCCESS;
        }

        foreach (glob($dir.'/*.log') ?: [] as $log) {
            clearstatcache(true, $log);
            if (is_file($log) && filesize($log) > $maxBytes * self::OVERSIZED_FACTOR) {
                $size = filesize($log);
                // Truncate in place: running processes keep their open handle.
                file_put_contents($log, '');
                $this->line('cleared '.basename($log).' ('.round($size / 1048576).' MB)');
            }
        }

        return self::SUCCESS;
    }
}
