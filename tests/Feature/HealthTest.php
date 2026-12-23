<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_it_returns_200_when_the_database_is_alive(): void
    {
        $this->getJson('/api/health/ready')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_it_returns_503_without_leaking_details_when_the_database_is_down(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new RuntimeException('secret database address'));

        $this->getJson('/api/health/ready')
            ->assertStatus(503)
            ->assertExactJson(['status' => 'not ready']);
    }
}
