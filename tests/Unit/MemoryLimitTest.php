<?php

namespace Tests\Unit;

use App\Support\MemoryLimit;
use PHPUnit\Framework\TestCase;

class MemoryLimitTest extends TestCase
{
    public function test_it_raises_a_lower_limit_and_never_lowers_one(): void
    {
        $original = (string) ini_get('memory_limit');

        try {
            ini_set('memory_limit', '1536M');

            MemoryLimit::atLeast('2G');
            $this->assertSame('2G', ini_get('memory_limit'));

            MemoryLimit::atLeast();
            $this->assertSame('2G', ini_get('memory_limit'));

            ini_set('memory_limit', '-1');
            MemoryLimit::atLeast();
            $this->assertSame('-1', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $original);
        }
    }

    /** Commands and scheduled tasks start here: without the call they run with the server's 128 MB. */
    public function test_artisan_raises_the_limit_before_the_app_boots(): void
    {
        $artisan = (string) file_get_contents(dirname(__DIR__, 2).'/artisan');

        $this->assertStringContainsString('App\Support\MemoryLimit::atLeast();', $artisan);
        $this->assertLessThan(strpos($artisan, 'bootstrap/app.php'), strpos($artisan, 'MemoryLimit::atLeast'));
    }
}
