<?php

namespace Tests\Feature;

use Tests\TestCase;

class MetNumMultipleRootsSuggestionTest extends TestCase
{
    public function test_multiple_roots_generates_four_suggested_initial_values_from_two_sign_change_intervals(): void
    {
        $response = $this->postJson('/metnum/calculate', [
            'method' => 'multiple_roots',
            'function' => 'x^2 + 2*x - 1.25',
            'f_prime' => '2*x + 2',
            'f_double_prime' => '2',
            'tolerance' => 0.001,
            'max_iterations' => 100,
        ]);

        $response->assertOk();
        $response->assertJsonPath('method', 'multiple_roots');
        $response->assertJsonPath('detected_pairs.0.from', -3);
        $response->assertJsonPath('detected_pairs.0.to', -2);
        $response->assertJsonPath('detected_pairs.1.from', 0);
        $response->assertJsonPath('detected_pairs.1.to', 1);
        $response->assertJsonPath('suggested_initial_values.0', -3);
        $response->assertJsonPath('suggested_initial_values.1', -2);
        $response->assertJsonPath('suggested_initial_values.2', 0);
        $response->assertJsonPath('suggested_initial_values.3', 1);

        $results = $response->json('results');

        $this->assertCount(4, $results);
        $this->assertCount(19, $response->json('scan_points'));
        $this->assertEquals([-3.0, -2.0, 0.0, 1.0], array_values(array_column($results, 'initial_value')));
    }

    public function test_multiple_roots_includes_exact_roots_without_sign_change_pairs(): void
    {
        $response = $this->postJson('/metnum/calculate', [
            'method' => 'multiple_roots',
            'function' => 'x^3 - 2*x^2 + x',
            'f_prime' => '3*x^2 - 4*x + 1',
            'f_double_prime' => '6*x - 4',
            'tolerance' => 0.001,
            'max_iterations' => 100,
        ]);

        $response->assertOk();
        $response->assertJsonPath('method', 'multiple_roots');
        $response->assertJsonCount(0, 'detected_pairs');

        $exactRoots = array_map('floatval', $response->json('exact_roots') ?? []);
        $suggested = array_map('floatval', $response->json('suggested_initial_values') ?? []);

        $this->assertContains(0.0, $exactRoots);
        $this->assertContains(1.0, $exactRoots);
        $this->assertContains(0.0, $suggested);
        $this->assertContains(1.0, $suggested);
    }

    public function test_multiple_roots_detects_expected_pairs_for_negative_leading_coefficient_function(): void
    {
        $response = $this->postJson('/metnum/calculate', [
            'method' => 'multiple_roots',
            'function' => '-2.5*x^2-6.2*x+2.2',
            'tolerance' => 0.001,
            'max_iterations' => 100,
        ]);

        $response->assertOk();
        $response->assertJsonPath('method', 'multiple_roots');
        $response->assertJsonPath('detected_pairs.0.from', -3);
        $response->assertJsonPath('detected_pairs.0.to', -2);
        $response->assertJsonPath('detected_pairs.1.from', 0);
        $response->assertJsonPath('detected_pairs.1.to', 1);
        $response->assertJsonPath('suggested_initial_values.0', -3);
        $response->assertJsonPath('suggested_initial_values.1', -2);
        $response->assertJsonPath('suggested_initial_values.2', 0);
        $response->assertJsonPath('suggested_initial_values.3', 1);

        $pairs = $response->json('detected_pairs');
        $this->assertIsArray($pairs);

        foreach ($pairs as $pair) {
            $this->assertFalse(
                ((int) ($pair['from'] ?? 0) === 2) && ((int) ($pair['to'] ?? 0) === 3),
                'No debe detectar incorrectamente el par (2,3).'
            );
        }
    }
}
