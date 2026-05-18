<?php

namespace Tests\Unit;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\MultipleRootsMethod;
use PHPUnit\Framework\TestCase;

class MultipleRootsMethodTest extends TestCase
{
    public function test_it_calculates_a_root_with_one_valid_initial_value(): void
    {
        $method = new MultipleRootsMethod(new MathEvaluator());

        $result = $method->solve(
            'x^2 - 2*x + 1',
            '2*x - 2',
            '2',
            [1.5],
            0.001,
            100
        );

        $this->assertEquals('multiple_roots', $result['method']);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['results']);
        $this->assertTrue($result['results'][0]['success']);
        $this->assertEqualsWithDelta(1.0, $result['results'][0]['root'], 0.001);
    }

    public function test_it_generates_multiple_tables_for_multiple_initial_values(): void
    {
        $method = new MultipleRootsMethod(new MathEvaluator());

        $result = $method->solve(
            'x^2 - 2*x + 1',
            '2*x - 2',
            '2',
            [1.2, 1.8, -0.5],
            0.001,
            100
        );

        $this->assertCount(3, $result['results']);
        $this->assertSame(1.2, $result['results'][0]['initial_value']);
        $this->assertSame(1.8, $result['results'][1]['initial_value']);
        $this->assertSame(-0.5, $result['results'][2]['initial_value']);
    }

    public function test_it_stops_a_table_when_denominator_is_zero(): void
    {
        $method = new MultipleRootsMethod(new MathEvaluator());

        $result = $method->solve(
            'x^2',
            '2*x',
            '2',
            [0.0, 2.0],
            0.001,
            100
        );

        $this->assertFalse($result['success']);
        $this->assertFalse($result['results'][0]['success']);
        $this->assertStringContainsString('denominador es cero', $result['results'][0]['message']);
        $this->assertTrue($result['results'][1]['success']);
    }
}
