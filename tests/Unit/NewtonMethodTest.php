<?php

namespace Tests\Unit;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\NewtonMethod;
use PHPUnit\Framework\TestCase;

class NewtonMethodTest extends TestCase
{
    public function test_newton_converges_for_a_known_function(): void
    {
        $method = new NewtonMethod(new MathEvaluator());

        $result = $method->solve('x^2 - 2', '2*x', 1.5, 0.001, 100);

        $this->assertTrue($result['success']);
        $this->assertEquals('newton', $result['method']);
        $this->assertEqualsWithDelta(sqrt(2), $result['root'], 0.001);
        $this->assertNotEmpty($result['steps']);
        $this->assertSame('manual', $result['derivative_source']);
        $this->assertSame('2*x', $result['derivative_expression']);
        $this->assertIsNumeric($result['final_derivative_value']);
    }

    public function test_newton_stops_when_derivative_is_zero(): void
    {
        $method = new NewtonMethod(new MathEvaluator());

        $result = $method->solve('x^3', '3*x^2', 0.0, 0.001, 100);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['iterations']);
        $this->assertSame([], $result['steps']);
        $this->assertStringContainsString("f'(xi) es cero", $result['message']);
    }

    public function test_newton_uses_automatic_derivative_when_f_prime_is_empty(): void
    {
        $method = new NewtonMethod(new MathEvaluator());

        $result = $method->solve('x^2 - 2', '', 1.5, 0.001, 100);

        $this->assertTrue($result['success']);
        $this->assertEqualsWithDelta(sqrt(2), $result['root'], 0.001);
        $this->assertNotEmpty($result['steps']);
        $this->assertSame('symbolic', $result['derivative_source']);
        $this->assertSame('2*x', $result['derivative_expression']);
        $this->assertIsNumeric($result['final_derivative_value']);
    }

    public function test_newton_marks_derivative_as_numeric_when_symbolic_expression_is_not_supported(): void
    {
        $method = new NewtonMethod(new MathEvaluator());

        $result = $method->solve('sin(x)', '', 3.0, 0.001, 100);

        $this->assertArrayHasKey('derivative_source', $result);
        $this->assertSame('numeric', $result['derivative_source']);
        $this->assertNull($result['derivative_expression']);
        $this->assertIsNumeric($result['final_derivative_value']);
    }

    public function test_newton_does_not_mark_success_when_t_is_greater_than_tolerance_at_max_iterations(): void
    {
        $method = new NewtonMethod(new MathEvaluator());

        $result = $method->solve(
            'x^3 - 6*x^2 + 11*x - 6.1',
            '3*x^2 - 12*x + 11',
            3.5,
            0.001,
            1
        );

        $this->assertFalse($result['success']);
        $this->assertSame(1, $result['iterations']);
        $this->assertNotEmpty($result['steps']);
        $this->assertGreaterThan(0.001, $result['steps'][0]['t']);
        $this->assertSame(
            'No se alcanzó la tolerancia en el número máximo de iteraciones.',
            $result['message']
        );
    }
}
