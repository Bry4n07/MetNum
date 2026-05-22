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
        ?string $derivativeFunction,
        float $xi,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        $steps = [];
        $manualDerivative = $derivativeFunction !== null && trim($derivativeFunction) !== '';
        $symbolicDerivative = $manualDerivative ? null : $this->evaluator->derivePolynomial($function, 1);
        $derivativeSource = $manualDerivative
            ? 'manual'
            : ($symbolicDerivative !== null ? 'symbolic' : 'numeric');
        $derivativeExpression = $manualDerivative
            ? trim((string) $derivativeFunction)
            : $symbolicDerivative;
        $lastDerivativeValue = null;

        for ($i = 1; $i <= $maxIterations; $i++) {
            $fXi = $this->evaluator->evaluate($function, $xi);
            $fPrimeXi = $manualDerivative
                ? $this->evaluator->evaluate((string) $derivativeFunction, $xi)
                : $this->evaluator->approximateFirstDerivative($function, $xi);
            $lastDerivativeValue = $fPrimeXi;

            if ($fPrimeXi == 0.0) {
                return [
                    'method' => 'newton',
                    'root' => null,
                    'tolerance' => $tolerance,
                    'iterations' => $i - 1,
                    'message' => 'No se puede continuar con Newton: f\'(xi) es cero.',
                    'success' => false,
                    'steps' => $steps,
                    'derivative_source' => $derivativeSource,
                    'derivative_expression' => $derivativeExpression,
                    'final_derivative_value' => $lastDerivativeValue,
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

            if ($t <= $tolerance) {
                return [
                    'method' => 'newton',
                    'root' => $xr,
                    'tolerance' => $tolerance,
                    'iterations' => $i,
                    'message' => 'Newton convergio correctamente.',
                    'success' => true,
                    'steps' => $steps,
                    'derivative_source' => $derivativeSource,
                    'derivative_expression' => $derivativeExpression,
                    'final_derivative_value' => $lastDerivativeValue,
                ];
            }

            $xi = $xr;
        }

        return [
            'method' => 'newton',
            'root' => $xi,
            'tolerance' => $tolerance,
            'iterations' => $maxIterations,
            'message' => 'No se alcanzó la tolerancia en el número máximo de iteraciones.',
            'success' => false,
            'steps' => $steps,
            'derivative_source' => $derivativeSource,
            'derivative_expression' => $derivativeExpression,
            'final_derivative_value' => $lastDerivativeValue,
        ];
    }
}
