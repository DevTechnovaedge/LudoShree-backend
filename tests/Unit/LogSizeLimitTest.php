<?php

namespace Tests\Unit;

use App\Logging\SizeRotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class LogSizeLimitTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/log-size-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_log_rotates_at_the_size_limit_and_keeps_only_the_set_number_of_copies(): void
    {
        $path = $this->dir.'/laravel.log';
        $logger = new Logger('test', [new SizeRotatingFileHandler($path, 2000, 3, Level::Debug)]);

        for ($i = 0; $i < 400; $i++) {
            $logger->info(str_repeat('x', 50).' line '.$i);
        }

        $this->assertFileExists($path);
        $this->assertLessThan(2000 + 200, filesize($path));
        $this->assertFileExists($path.'.1');
        $this->assertFileExists($path.'.3');
        $this->assertFileDoesNotExist($path.'.4');

        foreach (glob($this->dir.'/laravel.log*') as $file) {
            if (str_ends_with($file, '.rotate-lock')) {
                continue;
            }
            $this->assertLessThanOrEqual(2000 + 200, filesize($file), basename($file));
        }
    }

    public function test_logging_keeps_working_after_rotation(): void
    {
        $path = $this->dir.'/laravel.log';
        $logger = new Logger('test', [new SizeRotatingFileHandler($path, 500, 2, Level::Debug)]);

        for ($i = 0; $i < 40; $i++) {
            $logger->info(str_repeat('y', 40));
        }
        $logger->info('last line after rotations');

        $this->assertStringContainsString('last line after rotations', (string) file_get_contents($path));
    }
}
