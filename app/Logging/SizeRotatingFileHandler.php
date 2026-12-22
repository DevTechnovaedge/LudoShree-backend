<?php

namespace App\Logging;

use Monolog\Handler\StreamHandler;
use Monolog\LogRecord;

/**
 * One log file that rotates once it reaches a size limit, keeping a fixed
 * number of old copies. Laravel's daily channel caps by day only, and one busy
 * day of debug logging can still grow to gigabytes.
 */
class SizeRotatingFileHandler extends StreamHandler
{
    public function __construct(
        string $path,
        private int $maxBytes = 20 * 1024 * 1024,
        private int $keepFiles = 5,
        $level = \Monolog\Level::Debug,
        bool $bubble = true,
        ?int $filePermission = null,
        bool $useLocking = false,
    ) {
        parent::__construct($path, $level, $bubble, $filePermission, $useLocking);
    }

    protected function write(LogRecord $record): void
    {
        $path = $this->url;
        clearstatcache(true, $path);
        if (is_string($path) && is_file($path) && filesize($path) >= $this->maxBytes) {
            $this->rotate($path);
        }

        parent::write($record);
    }

    private function rotate(string $path): void
    {
        // Another worker may be rotating at the same moment.
        $lock = @fopen($path.'.rotate-lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            return;
        }

        try {
            clearstatcache(true, $path);
            if (! is_file($path) || filesize($path) < $this->maxBytes) {
                return;
            }

            $this->close();

            for ($i = $this->keepFiles; $i >= 1; $i--) {
                $from = $i === 1 ? $path : $path.'.'.($i - 1);
                $to = $path.'.'.$i;
                if ($i === $this->keepFiles && is_file($to)) {
                    @unlink($to);
                }
                if (is_file($from)) {
                    @rename($from, $to);
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
