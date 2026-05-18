<?php

namespace Tests\Unit;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\MullerMethod;
use PHPUnit\Framework\TestCase;

class MullerMethodTest extends TestCase
{
    public function test_it_calculates_a_real_root_with_valid_initial_values(): void
    {
        $method = new MullerMethod(new MathEvaluator());

        $result = $method->solve('x^3 - x - 2', 1.0, 1.5, 2.0, 0.001, 100);

        $this->assertTrue($result['success']);
        $this->assertSame('muller', $result['method']);
        $this->assertEqualsWithDelta(1.5213, $result['root'], 0.01);
        $this->assertNotEmpty($result['steps']);
    }

    public function test_it_stops_if_discriminant_is_negative(): void
    {
        $method = new MullerMethod(new MathEvaluator());

        $result = $method->solve('x^2 + 1', -1.0, 0.0, 1.0, 0.001, 100);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['iterations']);
        $this->assertStringContainsString(
            'El método generó una raíz compleja. Esta versión solo trabaja con raíces reales.',
            $result['message']
        );
    }

    public function test_it_stops_if_denominator_is_zero(): void
    {
        $method = new MullerMethod(new MathEvaluator());

        $result = $method->solve('0', 0.0, 1.0, 2.0, 0.001, 100);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['iterations']);
        $this->assertStringContainsString('denominador es cero', $result['message']);
    }
}
