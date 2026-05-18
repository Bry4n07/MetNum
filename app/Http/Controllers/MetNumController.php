<?php

namespace App\Http\Controllers;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\BisectionMethod;
use App\Services\MetNum\Methods\FalsePositionMethod;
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
            'method' => ['required', 'string', 'in:bisection,false_position,newton,secant'],
            'function' => ['required', 'string'],
            'a' => ['required_if:method,bisection,false_position', 'numeric'],
            'b' => ['required_if:method,bisection,false_position', 'numeric'],
            'xi' => ['required_if:method,newton,secant', 'numeric'],
            'xi_1' => ['required_if:method,secant', 'numeric'],
            'f_prime' => ['required_if:method,newton', 'string'],
            'tolerance' => ['nullable', 'numeric', 'gt:0'],
            'max_iterations' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $method = $validated['method'];
        $function = $validated['function'];
        $a = isset($validated['a']) ? (float) $validated['a'] : null;
        $b = isset($validated['b']) ? (float) $validated['b'] : null;
        $xi = isset($validated['xi']) ? (float) $validated['xi'] : null;
        $xi1 = isset($validated['xi_1']) ? (float) $validated['xi_1'] : null;
        $fPrime = $validated['f_prime'] ?? null;
        $tolerance = isset($validated['tolerance']) ? (float) $validated['tolerance'] : 0.001;
        $maxIterations = isset($validated['max_iterations']) ? (int) $validated['max_iterations'] : 100;

        $evaluator = new MathEvaluator();

        try {
            $result = match ($method) {
                'bisection' => (new BisectionMethod($evaluator))->solve($function, (float) $a, (float) $b, $tolerance, $maxIterations),
                'false_position' => (new FalsePositionMethod($evaluator))->solve($function, (float) $a, (float) $b, $tolerance, $maxIterations),
                'newton' => (new NewtonMethod($evaluator))->solve($function, (string) $fPrime, (float) $xi, $tolerance, $maxIterations),
                'secant' => (new SecantMethod($evaluator))->solve($function, (float) $xi1, (float) $xi, $tolerance, $maxIterations),
            };

            return response()->json($result);
        } catch (Throwable $exception) {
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
