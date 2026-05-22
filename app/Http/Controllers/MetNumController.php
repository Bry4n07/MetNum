<?php

namespace App\Http\Controllers;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\BisectionMethod;
use App\Services\MetNum\Methods\FalsePositionMethod;
use App\Services\MetNum\Methods\LagrangeInterpolationMethod;
use App\Services\MetNum\Methods\LinearInterpolationMethod;
use App\Services\MetNum\Methods\MullerMethod;
use App\Services\MetNum\Methods\MultipleRootsMethod;
use App\Services\MetNum\Methods\NewtonMethod;
use App\Services\MetNum\Methods\SecantMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MetNumController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('MetNum/Index');
    }

    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'method' => ['required', 'string', 'in:bisection,false_position,newton,secant,multiple_roots,muller,linear_interpolation,lagrange_interpolation'],
            'function' => ['required_unless:method,linear_interpolation,lagrange_interpolation', 'string'],
            'a' => ['required_if:method,bisection,false_position', 'numeric'],
            'b' => ['required_if:method,bisection,false_position', 'numeric'],
            'xi' => ['required_if:method,newton,secant', 'numeric'],
            'xi_1' => ['required_if:method,secant', 'numeric'],
            'x0' => ['required_if:method,muller,lagrange_interpolation', 'numeric'],
            'x1' => ['required_if:method,muller,linear_interpolation,lagrange_interpolation', 'numeric'],
            'x2' => ['required_if:method,muller,linear_interpolation', 'numeric'],
            'x' => ['required_if:method,linear_interpolation,lagrange_interpolation', 'numeric'],
            'y0' => ['required_if:method,lagrange_interpolation', 'numeric'],
            'y1' => ['required_if:method,linear_interpolation,lagrange_interpolation', 'numeric'],
            'y2' => ['required_if:method,linear_interpolation', 'numeric'],
            'f_prime' => ['nullable', 'string'],
            'f_double_prime' => ['nullable', 'string'],
            'x0_1' => ['nullable', 'numeric'],
            'x0_2' => ['nullable', 'numeric'],
            'x0_3' => ['nullable', 'numeric'],
            'x0_4' => ['nullable', 'numeric'],
            'tolerance' => ['nullable', 'numeric', 'gt:0'],
            'max_iterations' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $method = $validated['method'];
        $function = $validated['function'] ?? '';
        $a = isset($validated['a']) ? (float) $validated['a'] : null;
        $b = isset($validated['b']) ? (float) $validated['b'] : null;
        $xi = isset($validated['xi']) ? (float) $validated['xi'] : null;
        $xi1 = isset($validated['xi_1']) ? (float) $validated['xi_1'] : null;
        $x = isset($validated['x']) ? (float) $validated['x'] : null;
        $x0 = isset($validated['x0']) ? (float) $validated['x0'] : null;
        $x1 = isset($validated['x1']) ? (float) $validated['x1'] : null;
        $x2 = isset($validated['x2']) ? (float) $validated['x2'] : null;
        $y0 = isset($validated['y0']) ? (float) $validated['y0'] : null;
        $y1 = isset($validated['y1']) ? (float) $validated['y1'] : null;
        $y2 = isset($validated['y2']) ? (float) $validated['y2'] : null;
        $fPrime = $validated['f_prime'] ?? null;
        $fDoublePrime = $validated['f_double_prime'] ?? null;
        $initialValues = array_values(array_filter(
            [
                $validated['x0_1'] ?? null,
                $validated['x0_2'] ?? null,
                $validated['x0_3'] ?? null,
                $validated['x0_4'] ?? null,
            ],
            static fn ($value) => $value !== null && $value !== ''
        ));
        $tolerance = isset($validated['tolerance']) ? (float) $validated['tolerance'] : 0.001;
        $maxIterations = isset($validated['max_iterations']) ? (int) $validated['max_iterations'] : 100;

        $evaluator = new MathEvaluator();
        $multipleRootsScanData = [
            'scan_points' => [],
            'exact_roots' => [],
            'detected_pairs' => [],
            'suggested_initial_values' => [],
        ];

        try {
            if ($method === 'multiple_roots') {
                $multipleRootsScanData = $this->scanInitialValues($evaluator, $function, $tolerance);
                $suggestedValues = $multipleRootsScanData['suggested_initial_values'];
                $resolvedInitialValues = [];

                foreach ($initialValues as $value) {
                    $this->addUniqueValue($resolvedInitialValues, (float) $value);
                }

                foreach ($suggestedValues as $suggestedValue) {
                    if (count($resolvedInitialValues) >= 4) {
                        break;
                    }

                    $this->addUniqueValue($resolvedInitialValues, $suggestedValue);
                }

                $initialValues = $resolvedInitialValues;
            }

            if ($method === 'multiple_roots' && $initialValues === []) {
                return response()->json([
                    'success' => false,
                    'method' => 'multiple_roots',
                    'tolerance' => $tolerance,
                    'results' => [],
                    'message' => 'No se encontraron valores iniciales sugeridos en el rango de -9 a 9.',
                    'chart_points' => [],
                    'scan_points' => $multipleRootsScanData['scan_points'],
                    'exact_roots' => $multipleRootsScanData['exact_roots'],
                    'detected_pairs' => $multipleRootsScanData['detected_pairs'],
                    'suggested_initial_values' => $multipleRootsScanData['suggested_initial_values'],
                ], 422);
            }

            $result = match ($method) {
                'bisection' => (new BisectionMethod($evaluator))->solve($function, (float) $a, (float) $b, $tolerance, $maxIterations),
                'false_position' => (new FalsePositionMethod($evaluator))->solve($function, (float) $a, (float) $b, $tolerance, $maxIterations),
                'newton' => (new NewtonMethod($evaluator))->solve($function, (string) $fPrime, (float) $xi, $tolerance, $maxIterations),
                'secant' => (new SecantMethod($evaluator))->solve($function, (float) $xi1, (float) $xi, $tolerance, $maxIterations),
                'muller' => (new MullerMethod($evaluator))->solve($function, (float) $x0, (float) $x1, (float) $x2, $tolerance, $maxIterations),
                'linear_interpolation' => (new LinearInterpolationMethod())->solve((float) $x, (float) $x1, (float) $y1, (float) $x2, (float) $y2),
                'lagrange_interpolation' => (new LagrangeInterpolationMethod())->solve((float) $x, (float) $x0, (float) $y0, (float) $x1, (float) $y1),
                'multiple_roots' => (new MultipleRootsMethod($evaluator))->solve(
                    $function,
                    (string) $fPrime,
                    (string) $fDoublePrime,
                    array_map(static fn ($value) => (float) $value, $initialValues),
                    $tolerance,
                    $maxIterations
                ),
            };

            if ($method === 'multiple_roots') {
                $result['scan_points'] = $multipleRootsScanData['scan_points'];
                $result['exact_roots'] = $multipleRootsScanData['exact_roots'];
                $result['detected_pairs'] = $multipleRootsScanData['detected_pairs'];
                $result['suggested_initial_values'] = $multipleRootsScanData['suggested_initial_values'];
            }

            return response()->json($result);
        } catch (Throwable $exception) {
            if ($method === 'multiple_roots') {
                return response()->json([
                    'success' => false,
                    'method' => 'multiple_roots',
                    'tolerance' => $tolerance,
                    'results' => [],
                    'message' => $exception->getMessage(),
                    'chart_points' => [],
                    'scan_points' => $multipleRootsScanData['scan_points'],
                    'exact_roots' => $multipleRootsScanData['exact_roots'],
                    'detected_pairs' => $multipleRootsScanData['detected_pairs'],
                    'suggested_initial_values' => $multipleRootsScanData['suggested_initial_values'],
                ], 422);
            }

            if (in_array($method, ['linear_interpolation', 'lagrange_interpolation'], true)) {
                return response()->json([
                    'success' => false,
                    'method' => $method,
                    'x' => $x,
                    'y' => null,
                    'message' => $exception->getMessage(),
                    'iterations' => [],
                ], 422);
            }

            return response()->json([
                'method' => $method,
                'root' => null,
                'tolerance' => $tolerance,
                'iterations' => 0,
                'message' => $exception->getMessage(),
                'success' => false,
                'steps' => [],
            ], 422);
        }
    }

    private function scanInitialValues(MathEvaluator $evaluator, string $function, float $tolerance): array
    {
        $scanPoints = [];
        $exactRoots = [];
        $detectedPairs = [];
        $suggested = [];
        $nearZeroThreshold = max($tolerance, 1e-8);
        $evaluatedValues = [];

        for ($x = -9; $x <= 9; $x++) {
            $fx = null;

            try {
                $candidate = $evaluator->evaluate($function, (float) $x);
                $fx = is_finite($candidate) ? $candidate : null;
            } catch (Throwable) {
                $fx = null;
            }

            $evaluatedValues[$x] = $fx;

            $sign = '?';
            if ($fx !== null) {
                if (abs($fx) <= $nearZeroThreshold) {
                    $sign = '0';
                    $this->addUniqueValue($exactRoots, (float) $x);
                    $this->addUniqueValue($suggested, (float) $x);
                } else {
                    $sign = $fx > 0 ? '+' : '-';
                }
            }

            $scanPoints[] = [
                'x' => $x,
                'fx' => $fx,
                'sign' => $sign,
            ];
        }

        for ($x = -9; $x <= 8; $x++) {
            $fxCurrent = $evaluatedValues[$x] ?? null;
            $fxNext = $evaluatedValues[$x + 1] ?? null;

            if ($fxCurrent === null || $fxNext === null) {
                continue;
            }

            if (($fxCurrent * $fxNext) < 0) {
                $detectedPairs[] = [
                    'from' => $x,
                    'to' => $x + 1,
                ];

                if (count($suggested) < 4) {
                    $this->addUniqueValue($suggested, (float) $x);
                }

                if (count($suggested) < 4) {
                    $this->addUniqueValue($suggested, (float) ($x + 1));
                }
            }
        }

        return [
            'scan_points' => $scanPoints,
            'exact_roots' => $exactRoots,
            'detected_pairs' => $detectedPairs,
            'suggested_initial_values' => array_slice($suggested, 0, 4),
        ];
    }

    private function addUniqueValue(array &$values, float $candidate): bool
    {
        foreach ($values as $existing) {
            if (abs($existing - $candidate) < 1e-8) {
                return false;
            }
        }

        $values[] = $candidate;

        return true;
    }
}
