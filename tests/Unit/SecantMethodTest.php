<?php

namespace Tests\Unit;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\SecantMethod;
use PHPUnit\Framework\TestCase;

class SecantMethodTest extends TestCase
{
    public function test_secant_converges_for_a_known_function(): void
    {
        $method = new SecantMethod(new MathEvaluator());

        $result = $method->solve('x^2 - 2', 1.0, 2.0, 0.001, 100);

        $this->assertTrue($result['success']);
        $this->assertEquals('secant', $result['method']);
        $this->assertEqualsWithDelta(sqrt(2), $result['root'], 0.001);
        $this->assertNotEmpty($result['steps']);
    }

    public function test_secant_stops_when_denominator_is_zero(): void
    {
        $method = new SecantMethod(new MathEvaluator());

        $result = $method->solve('x^2', 1.0, -1.0, 0.001, 100);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['iterations']);
        $this->assertSame([], $result['steps']);
        $this->assertStringContainsString('f(xi_1) - f(xi) es cero', $result['message']);
    }
}
