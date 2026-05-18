<?php

namespace App\Services\MetNum\Methods;

use App\Services\MetNum\MathEvaluator;

class NewtonMethod
{
    public function __construct(private readonly MathEvaluator $evaluator)
    {
    }

    public function solve(
        string $function,
        string $derivativeFunction,
        float $xi,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        $steps = [];

        for ($i = 1; $i <= $maxIterations; $i++) {
            $fXi = $this->evaluator->evaluate($function, $xi);
            $fPrimeXi = $this->evaluator->evaluate($derivativeFunction, $xi);

            if ($fPrimeXi == 0.0) {
                return [
                    'method' => 'newton',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'No se puede continuar con Newton: f\'(xi) es cero.',
                    'success' => false,
                    'steps' => $steps,
                ];
            }

            $xr = $xi - ($fXi / $fPrimeXi);
            $t = abs($xr - $xi);

            $steps[] = [
                'iteration' => $i,
                'xi' => $xi,
                'f_xi' => $fXi,
                'f_prime_xi' => $fPrimeXi,
                'xr' => $xr,
                't' => $t,
            ];

            if (abs($this->evaluator->evaluate($function, $xr)) < $tolerance || $t < $tolerance) {
                return [
                    'method' => 'newton',
                    'root' => $xr,
                    'tolerance' => $tolerance,
                    'iterations' => $i,
                    'message' => 'Newton convergio correctamente.',
                    'success' => true,
                    'steps' => $steps,
                ];
            }

            $xi = $xr;
        }

        return [
            'method' => 'newton',
            'root' => $xi,
            'tolerance' => $tolerance,
            'iterations' => $maxIterations,
            'message' => 'Newton no convergio en el maximo de iteraciones.',
            'success' => false,
            'steps' => $steps,
        ];
    }
}
