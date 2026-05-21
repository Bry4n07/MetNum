<?php

namespace Tests\Unit;

use App\Services\MetNum\Methods\LagrangeInterpolationMethod;
use PHPUnit\Framework\TestCase;

class LagrangeInterpolationMethodTest extends TestCase
{
    public function test_it_calculates_lagrange_interpolation_correctly(): void
    {
        $method = new LagrangeInterpolationMethod();

        $result = $method->solve(7.5, 5.0, 1.519, 10.0, 1.307);

        $this->assertTrue($result['success']);
        $this->assertSame('lagrange_interpolation', $result['method']);
        $this->assertEqualsWithDelta(1.413, $result['y'], 0.001);
        $this->assertCount(1, $result['iterations']);
    }

    public function test_it_stops_when_x0_and_x1_are_equal(): void
    {
        $method = new LagrangeInterpolationMethod();

        $result = $method->solve(3.0, 2.0, 4.0, 2.0, 8.0);

        $this->assertFalse($result['success']);
        $this->assertNull($result['y']);
        $this->assertSame([], $result['iterations']);
        $this->assertSame(
            'No se puede aplicar Lagrange porque los valores de x0 y x1 no pueden ser iguales.',
            $result['message']
        );
    }
}
