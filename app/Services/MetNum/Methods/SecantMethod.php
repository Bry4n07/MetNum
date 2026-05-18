<?php

namespace App\Services\MetNum\Methods;

use App\Services\MetNum\MathEvaluator;

class SecantMethod
{
    public function __construct(private readonly MathEvaluator $evaluator)
    {
    }

    public function solve(
        string $function,
        float $xi1,
        float $xi,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        $steps = [];

        for ($i = 1; $i <= $maxIterations; $i++) {
            $fXi1 = $this->evaluator->evaluate($function, $xi1);
            $fXi = $this->evaluator->evaluate($function, $xi);
            $denominator = $fXi1 - $fXi;

            if ($denominator == 0.0) {
                return [
                    'method' => 'secant',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'No se puede continuar con Secante: f(xi_1) - f(xi) es cero.',
                    'success' => false,
                    'steps' => $steps,
                ];
            }

            $xr = $xi - (($fXi * ($xi1 - $xi)) / $denominator);
            $t = abs($xr - $xi);

            $steps[] = [
                'iteration' => $i,
                'xi_1' => $xi1,
                'xi' => $xi,
                'f_xi_1' => $fXi1,
                'f_xi' => $fXi,
                'xr' => $xr,
                't' => $t,
            ];

            if (abs($this->evaluator->evaluate($function, $xr)) < $tolerance || $t < $tolerance) {
                return [
                    'method' => 'secant',
                    'root' => $xr,
                    'tolerance' => $tolerance,
                    'iterations' => $i,
                    'message' => 'Secante convergio correctamente.',
                    'success' => true,
                    'steps' => $steps,
                ];
            }

            $xi1 = $xi;
            $xi = $xr;
        }

        return [
            'method' => 'secant',
            'root' => $xi,
            'tolerance' => $tolerance,
            'iterations' => $maxIterations,
            'message' => 'Secante no convergio en el maximo de iteraciones.',
            'success' => false,
            'steps' => $steps,
        ];
    }
}
