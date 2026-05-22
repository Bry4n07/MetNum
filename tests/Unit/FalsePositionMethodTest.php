<?php

namespace Tests\Unit;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\FalsePositionMethod;
use PHPUnit\Framework\TestCase;

class FalsePositionMethodTest extends TestCase
{
    public function test_iteration_rows_keep_consistent_values_for_a_and_f_a(): void
    {
        $method = new FalsePositionMethod(new MathEvaluator());
        $evaluator = new MathEvaluator();

        $result = $method->solve('x^3 - x - 2', 1.0, 2.0, 0.001, 20);

        $this->assertNotEmpty($result['steps']);

        foreach ($result['steps'] as $row) {
            $expectedFa = $evaluator->evaluate('x^3 - x - 2', (float) $row['a']);
            $expectedFb = $evaluator->evaluate('x^3 - x - 2', (float) $row['b']);

            $this->assertEqualsWithDelta($expectedFa, (float) $row['f_a'], 1e-10);
            $this->assertEqualsWithDelta($expectedFb, (float) $row['f_b'], 1e-10);
        }
    }
}

