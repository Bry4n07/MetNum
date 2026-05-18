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
            'f_prime' => ['required_if:method,newton,multiple_roots', 'string'],
            'f_double_prime' => ['required_if:method,multiple_roots', 'string'],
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

        try {
            if ($method === 'multiple_roots' && $initialValues === []) {
                return response()->json([
                    'success' => false,
                    'method' => 'multiple_roots',
                    'tolerance' => $tolerance,
                    'results' => [],
                    'message' => 'Debes ingresar al menos un valor inicial.',
                    'chart_points' => [],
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
}
