<?php

namespace App\Services\MetNum\Methods;

class LagrangeInterpolationMethod
{
    public function solve(
        float $x,
        float $x0,
        float $y0,
        float $x1,
        float $y1
    ): array {
        $denominator = $x0 - $x1;

        if ($denominator == 0.0) {
            return [
                'success' => false,
                'method' => 'lagrange_interpolation',
                'x' => $x,
                'y' => null,
                'message' => 'No se puede aplicar Lagrange porque los valores de x0 y x1 no pueden ser iguales.',
                'iterations' => [],
            ];
        }

        $l0 = ($x - $x1) / $denominator;
        $l1 = ($x - $x0) / ($x1 - $x0);
        $fx = ($y0 * $l0) + ($y1 * $l1);

        return [
            'success' => true,
            'method' => 'lagrange_interpolation',
            'x' => $x,
            'y' => $fx,
            'message' => 'Calculo realizado correctamente.',
            'iterations' => [
                [
                    'i' => 1,
                    'x0' => $x0,
                    'y0' => $y0,
                    'x1' => $x1,
                    'y1' => $y1,
                    'l0' => $l0,
                    'l1' => $l1,
                    'f_x' => $fx,
                ],
            ],
        ];
    }
}
