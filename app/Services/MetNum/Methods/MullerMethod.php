<?php

namespace App\Services\MetNum\Methods;

use App\Services\MetNum\MathEvaluator;

class MullerMethod
{
    public function __construct(private readonly MathEvaluator $evaluator)
    {
    }

    public function solve(
        string $function,
        float $x0,
        float $x1,
        float $x2,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        $steps = [];

        for ($i = 1; $i <= $maxIterations; $i++) {
            $fX0 = $this->evaluator->evaluate($function, $x0);
            $fX1 = $this->evaluator->evaluate($function, $x1);
            $fX2 = $this->evaluator->evaluate($function, $x2);

            $h0 = $x1 - $x0;
            $h1 = $x2 - $x1;

            if ($h0 == 0.0 || $h1 == 0.0) {
                return [
                    'method' => 'muller',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'No se puede continuar: h0 o h1 es cero.',
                    'success' => false,
                    'steps' => $steps,
                ];
            }

            $d0 = ($fX1 - $fX0) / $h0;
            $d1 = ($fX2 - $fX1) / $h1;
            $h0h1 = $h1 + $h0;

            if ($h0h1 == 0.0) {
                return [
                    'method' => 'muller',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'No se puede continuar: h1 + h0 es cero.',
                    'success' => false,
                    'steps' => $steps,
                ];
            }

            $a = ($d1 - $d0) / $h0h1;
            $b = ($a * $h1) + $d1;
            $c = $fX2;
            $discriminant = ($b ** 2) - (4 * $a * $c);

            if ($discriminant < 0) {
                return [
                    'method' => 'muller',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'El método generó una raíz compleja. Esta versión solo trabaja con raíces reales.',
                    'success' => false,
                    'steps' => $steps,
                ];
            }

            $d = sqrt($discriminant);
            $denominator = abs($b + $d) > abs($b - $d) ? ($b + $d) : ($b - $d);

            if ($denominator == 0.0) {
                return [
                    'method' => 'muller',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'No se puede continuar: el denominador es cero.',
                    'success' => false,
                    'steps' => $steps,
                ];
            }

            $x3 = $x2 + ((-2 * $c) / $denominator);
            $err = $x3 == 0.0 ? INF : abs(($x3 - $x2) / $x3) * 100;

            $steps[] = [
                'iteration' => $i,
                'x0' => $x0,
                'x1' => $x1,
                'x2' => $x2,
                'f_x0' => $fX0,
                'f_x1' => $fX1,
                'f_x2' => $fX2,
                'h0' => $h0,
                'h1' => $h1,
                'd0' => $d0,
                'd1' => $d1,
                'a' => $a,
                'b' => $b,
                'c' => $c,
                'x3' => $x3,
                'err' => $err,
            ];

            if ($err <= $tolerance) {
                return [
                    'method' => 'muller',
                    'root' => $x3,
                    'tolerance' => $tolerance,
                    'iterations' => $i,
                    'message' => 'Muller convergio correctamente.',
                    'success' => true,
                    'steps' => $steps,
                ];
            }

            $x0 = $x1;
            $x1 = $x2;
            $x2 = $x3;
        }

        return [
            'method' => 'muller',
            'root' => $x2,
            'tolerance' => $tolerance,
            'iterations' => $maxIterations,
            'message' => 'Muller no convergio en el maximo de iteraciones.',
            'success' => false,
            'steps' => $steps,
        ];
    }
}
