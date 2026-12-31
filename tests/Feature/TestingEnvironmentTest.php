<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestingEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_run_on_the_separate_postgresql_test_database(): void
    {
        $this->assertSame('broken-on-purpose', app()->environment());
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('plugme_test', DB::scalar('select current_database()'));
    }
}
