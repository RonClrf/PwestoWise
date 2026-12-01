<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            'psgc.cloud/api/v2/provinces' => Http::response([
                ['code' => '0201500000', 'name' => 'Cagayan'],
            ], 200),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
