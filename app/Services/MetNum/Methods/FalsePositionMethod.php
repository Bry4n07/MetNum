<?php

namespace App\Services\MetNum\Methods;

use App\Services\MetNum\MathEvaluator;
use RuntimeException;

class FalsePositionMethod
{
    public function __construct(private readonly MathEvaluator $evaluator)
    {
    }

    public function solve(
        string $function,
        float $a,
        float $b,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        $fa = $this->evaluator->evaluate($function, $a);
        $fb = $this->evaluator->evaluate($function, $b);

        if ($fa * $fb >= 0) {
            return [
                'method' => 'false_position',
                'root' => null,
                'tolerance' => $tolerance,
                'iterations' => 0,
                'message' => 'No se puede aplicar Regla Falsa: no hay cambio de signo en [a, b].',
                'success' => false,
                'steps' => [],
            ];
        }

        $steps = [];
        $previousXr = null;

        for ($i = 1; $i <= $maxIterations; $i++) {
            $fa = $this->evaluator->evaluate($function, $a);
            $fb = $this->evaluator->evaluate($function, $b);
            $denominator = $fb - $fa;

            if ($denominator == 0.0) {
                throw new RuntimeException('No se puede continuar: f(b) - f(a) es cero.');
            }

            $xr = (($a * $fb) - ($b * $fa)) / $denominator;
            $fxr = $this->evaluator->evaluate($function, $xr);
            $t = $previousXr === null ? null : abs($xr - $previousXr);

            $steps[] = [
                'iteration' => $i,
                'a' => $a,
                'b' => $b,
                'xr' => $xr,
                'f_a' => $fa,
                'f_b' => $fb,
                'f_xr' => $fxr,
                't' => $t,
            ];

            if ($t !== null && $t <= $tolerance) {
                return [
                    'method' => 'false_position',
                    'root' => $xr,
                    'tolerance' => $tolerance,
                    'iterations' => $i,
                    'message' => 'Regla Falsa convergio correctamente.',
                    'success' => true,
                    'steps' => $steps,
                ];
            }

            if ($fa * $fxr < 0) {
                $b = $xr;
            } else {
                $a = $xr;
            }

            $previousXr = $xr;
        }

        return [
            'method' => 'false_position',
            'root' => $previousXr,
            'tolerance' => $tolerance,
            'iterations' => $maxIterations,
            'message' => 'No se alcanzó la tolerancia en el número máximo de iteraciones.',
            'success' => false,
            'steps' => $steps,
        ];
    }
}
