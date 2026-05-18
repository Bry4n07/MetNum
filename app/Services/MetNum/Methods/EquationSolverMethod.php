<?php

namespace App\Services\MetNum\Methods;

class EquationSolverMethod
{
    public function solve(
        float $a11,
        float $a12,
        float $a13,
        float $b1,
        float $a21,
        float $a22,
        float $a23,
        float $b2,
        float $a31,
        float $a32,
        float $a33,
        float $b3,
        float $x0 = 0.0,
        float $y0 = 0.0,
        float $z0 = 0.0,
        float $tolerance = 0.001,
        int $maxIterations = 100
    ): array {
        if ($a11 == 0.0 || $a22 == 0.0 || $a33 == 0.0) {
            return [
                'success' => false,
                'method' => 'equation_solver',
                'tolerance' => $tolerance,
                'solution' => null,
                'root' => null,
                'iterations' => [],
                'message' => 'No se puede aplicar Gauss-Seidel porque hay un cero en la diagonal principal (a11, a22 o a33).',
            ];
        }

        $x = $x0;
        $y = $y0;
        $z = $z0;
        $rows = [];

        for ($i = 1; $i <= $maxIterations; $i++) {
            $xNew = ($b1 - ($a12 * $y) - ($a13 * $z)) / $a11;
            $yNew = ($b2 - ($a21 * $xNew) - ($a23 * $z)) / $a22;
            $zNew = ($b3 - ($a31 * $xNew) - ($a32 * $yNew)) / $a33;

            $ex = abs($xNew - $x);
            $ey = abs($yNew - $y);
            $ez = abs($zNew - $z);

            $rows[] = [
                'iteration' => $i,
                'x' => $xNew,
                'y' => $yNew,
                'z' => $zNew,
                'ex' => $ex,
                'ey' => $ey,
                'ez' => $ez,
            ];

            $x = $xNew;
            $y = $yNew;
            $z = $zNew;

            if ($ex <= $tolerance && $ey <= $tolerance && $ez <= $tolerance) {
                return [
                    'success' => true,
                    'method' => 'equation_solver',
                    'tolerance' => $tolerance,
                    'solution' => [
                        'x' => $x,
                        'y' => $y,
                        'z' => $z,
                    ],
                    'root' => [
                        'x' => $x,
                        'y' => $y,
                        'z' => $z,
                    ],
                    'iterations' => $rows,
                    'message' => 'Gauss-Seidel convergio correctamente.',
                ];
            }
        }

        return [
            'success' => false,
            'method' => 'equation_solver',
            'tolerance' => $tolerance,
            'solution' => [
                'x' => $x,
                'y' => $y,
                'z' => $z,
            ],
            'root' => [
                'x' => $x,
                'y' => $y,
                'z' => $z,
            ],
            'iterations' => $rows,
            'message' => 'Gauss-Seidel no convergio en el maximo de iteraciones.',
        ];
    }
}
