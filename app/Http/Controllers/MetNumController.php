<?php

namespace App\Http\Controllers;

use App\Services\MetNum\MathEvaluator;
use App\Services\MetNum\Methods\BisectionMethod;
use App\Services\MetNum\Methods\FalsePositionMethod;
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
            'method' => ['required', 'string', 'in:bisection,false_position'],
            'function' => ['required', 'string'],
            'a' => ['required', 'numeric'],
            'b' => ['required', 'numeric'],
            'tolerance' => ['nullable', 'numeric', 'gt:0'],
            'max_iterations' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $method = $validated['method'];
        $function = $validated['function'];
        $a = (float) $validated['a'];
        $b = (float) $validated['b'];
        $tolerance = isset($validated['tolerance']) ? (float) $validated['tolerance'] : 0.001;
        $maxIterations = isset($validated['max_iterations']) ? (int) $validated['max_iterations'] : 100;

        $evaluator = new MathEvaluator();

        try {
            $solver = match ($method) {
                'bisection' => new BisectionMethod($evaluator),
                'false_position' => new FalsePositionMethod($evaluator),
            };

            $result = $solver->solve($function, $a, $b, $tolerance, $maxIterations);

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
