<?php

namespace App\Services\MetNum\Methods;

class LinearInterpolationMethod
{
    public function solve(
        float $x,
        float $x1,
        float $y1,
        float $x2,
        float $y2
    ): array {
        $denominator = $x2 - $x1;

        if ($denominator == 0.0) {
            return [
                'success' => false,
                'method' => 'linear_interpolation',
                'x' => $x,
                'y' => null,
                'message' => 'No se puede aplicar interpolación lineal porque x1 y x2 no pueden ser iguales.',
                'iterations' => [],
            ];
        }

        $y = (($x - $x1) / $denominator) * ($y2 - $y1) + $y1;

        return [
            'success' => true,
            'method' => 'linear_interpolation',
            'x' => $x,
            'y' => $y,
            'message' => 'Calculo realizado correctamente.',
            'iterations' => [
                [
                    'x' => $x,
                    'x1' => $x1,
                    'y1' => $y1,
                    'x2' => $x2,
                    'y2' => $y2,
                    'y' => $y,
                ],
            ],
        ];
    }
}
