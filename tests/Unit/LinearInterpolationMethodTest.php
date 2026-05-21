<?php

namespace Tests\Unit;

use App\Services\MetNum\Methods\LinearInterpolationMethod;
use PHPUnit\Framework\TestCase;

class LinearInterpolationMethodTest extends TestCase
{
    public function test_it_calculates_linear_interpolation_correctly(): void
    {
        $method = new LinearInterpolationMethod();

        $result = $method->solve(3.5, 3.0, 91.0, 4.0, 135.0);

        $this->assertTrue($result['success']);
        $this->assertSame('linear_interpolation', $result['method']);
        $this->assertEqualsWithDelta(113.0, $result['y'], 1e-10);
        $this->assertCount(1, $result['iterations']);
    }

    public function test_it_stops_when_x1_and_x2_are_equal(): void
    {
        $method = new LinearInterpolationMethod();

        $result = $method->solve(3.0, 2.0, 4.0, 2.0, 8.0);

        $this->assertFalse($result['success']);
        $this->assertNull($result['y']);
        $this->assertSame([], $result['iterations']);
        $this->assertSame(
            'No se puede aplicar interpolación lineal porque x1 y x2 no pueden ser iguales.',
            $result['message']
        );
    }
}
