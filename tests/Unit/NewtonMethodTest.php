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
}
