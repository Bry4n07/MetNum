<?php

namespace Tests\Unit;

use App\Services\MetNum\Methods\EquationSolverMethod;
use PHPUnit\Framework\TestCase;

class EquationSolverMethodTest extends TestCase
{
    public function test_it_solves_a_valid_3x3_system(): void
    {
        $method = new EquationSolverMethod();

        $result = $method->solve(
            6, 2, 1, 22,
            -1, 8, 2, 30,
            1, -1, 6, 23,
            0, 0, 0,
            0.001,
            100
        );

        $this->assertTrue($result['success']);
        $this->assertSame('equation_solver', $result['method']);
        $this->assertNotNull($result['solution']);
        $this->assertEqualsWithDelta(2.0, $result['solution']['x'], 0.01);
        $this->assertEqualsWithDelta(3.0, $result['solution']['y'], 0.01);
        $this->assertEqualsWithDelta(4.0, $result['solution']['z'], 0.01);
        $this->assertNotEmpty($result['iterations']);
    }

    public function test_it_stops_if_diagonal_contains_zero(): void
    {
        $method = new EquationSolverMethod();

        $result = $method->solve(
            0, 2, 1, 22,
            -1, 8, 2, 30,
            1, -1, 6, 23
        );

        $this->assertFalse($result['success']);
        $this->assertNull($result['solution']);
        $this->assertSame([], $result['iterations']);
        $this->assertStringContainsString('cero en la diagonal principal', $result['message']);
    }

    public function test_it_returns_false_when_not_converged_in_max_iterations(): void
    {
        $method = new EquationSolverMethod();

        $result = $method->solve(
            6, 2, 1, 22,
            -1, 8, 2, 30,
            1, -1, 6, 23,
            0, 0, 0,
            0.001,
            1
        );

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['iterations']);
        $this->assertSame(1, count($result['iterations']));
        $this->assertStringContainsString('no convergio', strtolower($result['message']));
    }
}
