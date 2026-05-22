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
            'x^3 - 2*x - 5',
            '3*x^2 - 2',
            '6*x',
            [2.0],
            0.001,
            100
        );

        $this->assertEquals('multiple_roots', $result['method']);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['results']);
        $this->assertTrue($result['results'][0]['success']);
        $this->assertEqualsWithDelta(2.09455, $result['results'][0]['root'], 0.001);
        $this->assertSame('manual', $result['first_derivative_source']);
        $this->assertSame('manual', $result['second_derivative_source']);
        $this->assertSame('3*x^2 - 2', $result['first_derivative_expression']);
        $this->assertSame('6*x', $result['second_derivative_expression']);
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

        $result = $method->solve('x^2', '2*x', '2', [0.0], 0.001, 100);

        $this->assertFalse($result['success']);
        $this->assertFalse($result['results'][0]['success']);
        $this->assertStringContainsString('denominador es cero', $result['results'][0]['message']);
    }

    public function test_it_uses_automatic_derivatives_when_they_are_empty(): void
    {
        $method = new MultipleRootsMethod(new MathEvaluator());

        $result = $method->solve(
            'x^3 - 2*x - 5',
            '',
            '',
            [2.0],
            0.001,
            100
        );

        $this->assertCount(1, $result['results']);
        $this->assertTrue($result['results'][0]['success']);
        $this->assertEqualsWithDelta(2.09455, $result['results'][0]['root'], 0.001);
        $this->assertSame('symbolic', $result['first_derivative_source']);
        $this->assertSame('symbolic', $result['second_derivative_source']);
        $this->assertSame('3*x^2 - 2', $result['first_derivative_expression']);
        $this->assertSame('6*x', $result['second_derivative_expression']);
        $this->assertIsNumeric($result['results'][0]['final_f_prime_value']);
        $this->assertIsNumeric($result['results'][0]['final_f_double_prime_value']);
        $this->assertIsNumeric($result['final_first_derivative_value']);
        $this->assertIsNumeric($result['final_second_derivative_value']);
    }

    public function test_it_marks_derivatives_as_numeric_when_symbolic_expression_is_not_supported(): void
    {
        $method = new MultipleRootsMethod(new MathEvaluator());

        $result = $method->solve(
            'sin(x)',
            '',
            '',
            [2.0],
            0.001,
            20
        );

        $this->assertSame('numeric', $result['first_derivative_source']);
        $this->assertSame('numeric', $result['second_derivative_source']);
        $this->assertNull($result['first_derivative_expression']);
        $this->assertNull($result['second_derivative_expression']);
    }
}
