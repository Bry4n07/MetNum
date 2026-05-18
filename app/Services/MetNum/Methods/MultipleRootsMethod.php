<?php

namespace App\Services\MetNum\Methods;

use App\Services\MetNum\MathEvaluator;

class MultipleRootsMethod
{
    public function __construct(private readonly MathEvaluator $evaluator)
    {
    }

    public function solve(
        string $function,
        string $derivativeFunction,
        string $secondDerivativeFunction,
        array $initialValues,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        $results = [];

        foreach ($initialValues as $initialValue) {
            $xi = (float) $initialValue;
            $rows = [];
            $root = null;
            $message = 'No convergio en el maximo de iteraciones.';
            $success = false;

            for ($i = 1; $i <= $maxIterations; $i++) {
                $fXi = $this->evaluator->evaluate($function, $xi);
                $fPrimeXi = $this->evaluator->evaluate($derivativeFunction, $xi);
                $fDoublePrimeXi = $this->evaluator->evaluate($secondDerivativeFunction, $xi);
                $denominator = ($fPrimeXi ** 2) - ($fXi * $fDoublePrimeXi);

                if ($denominator == 0.0) {
                    $message = 'No se puede continuar: el denominador es cero.';
                    break;
                }

                $xr = $xi - (($fXi * $fPrimeXi) / $denominator);
                $t = abs($xr - $xi);

                $rows[] = [
                    'iteration' => $i,
                    'xi' => $xi,
                    'f_xi' => $fXi,
                    'f_prime_xi' => $fPrimeXi,
                    'f_double_prime_xi' => $fDoublePrimeXi,
                    'xr' => $xr,
                    't' => $t,
                ];

                if (abs($this->evaluator->evaluate($function, $xr)) < $tolerance || $t < $tolerance) {
                    $root = $xr;
                    $message = 'Calculo realizado correctamente.';
                    $success = true;
                    break;
                }

                $xi = $xr;
                $root = $xr;
            }

            $results[] = [
                'initial_value' => (float) $initialValue,
                'root' => $root,
                'iterations' => $rows,
                'message' => $message,
                'success' => $success,
            ];
        }

        $overallSuccess = true;
        foreach ($results as $result) {
            if (!$result['success']) {
                $overallSuccess = false;
                break;
            }
        }

        return [
            'success' => $overallSuccess,
            'method' => 'multiple_roots',
            'tolerance' => $tolerance,
            'results' => $results,
            'chart_points' => $this->generateChartPoints($function, $initialValues),
        ];
    }

    private function generateChartPoints(string $function, array $initialValues): array
    {
        $minInitial = min($initialValues);
        $maxInitial = max($initialValues);
        $minX = $minInitial - 5.0;
        $maxX = $maxInitial + 5.0;

        if ($minX === $maxX) {
            $minX -= 1.0;
            $maxX += 1.0;
        }

        $samples = 120;
        $step = ($maxX - $minX) / $samples;
        $points = [];

        for ($i = 0; $i <= $samples; $i++) {
            $x = $minX + ($i * $step);

            try {
                $y = $this->evaluator->evaluate($function, $x);

                if (is_finite($y)) {
                    $points[] = ['x' => $x, 'y' => $y];
                }
            } catch (\Throwable) {
                // Ignora puntos invalidos para mantener la grafica util.
            }
        }

        return $points;
    }
}
