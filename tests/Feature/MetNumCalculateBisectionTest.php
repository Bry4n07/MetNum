<?php

namespace Tests\Feature;

use Tests\TestCase;

class MetNumCalculateBisectionTest extends TestCase
{
    public function test_bisection_endpoint_returns_successful_result(): void
    {
        $response = $this->postJson('/metnum/calculate', [
            'method' => 'bisection',
            'function' => 'x^3 - x - 2',
            'a' => 1,
            'b' => 2,
            'tolerance' => 0.001,
            'max_iterations' => 100,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('method', 'bisection');

        $json = $response->json();
        $this->assertNotNull($json['root']);
        $this->assertGreaterThan(0, $json['iterations']);
        $this->assertNotEmpty($json['steps']);
    }
}
