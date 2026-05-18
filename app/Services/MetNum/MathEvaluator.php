<?php

namespace App\Services\MetNum;

use InvalidArgumentException;
use RuntimeException;

class MathEvaluator
{
    private const FUNCTIONS = ['sin', 'cos', 'tan', 'sqrt', 'abs', 'log', 'exp', 'pow'];
    private const OPERATORS = ['+', '-', '*', '/', '^', 'u+', 'u-'];

    /**
     * Evaluate a function expression replacing x with a numeric value.
     */
    public function evaluate(string $expression, float $x): float
    {
        $normalized = strtolower(trim($expression));

        if ($normalized === '') {
            throw new InvalidArgumentException('La funcion no puede estar vacia.');
        }

        $allowedFunctionsPattern = implode('|', self::FUNCTIONS);

        if (!preg_match('/^[0-9x+\-*\/\^().,\s_a-z]+$/', $normalized)) {
            throw new InvalidArgumentException('La funcion contiene caracteres no permitidos.');
        }

        if (preg_match('/\b(?!x\b)(?!' . $allowedFunctionsPattern . '\b)[a-z_]+\b/', $normalized)) {
            throw new InvalidArgumentException('La funcion contiene palabras o funciones no permitidas.');
        }

        $numericResult = $this->evaluateRpn(
            $this->toRpn($this->tokenize($normalized, $x))
        );

        if (!is_finite($numericResult)) {
            throw new RuntimeException('El resultado de la funcion no es finito.');
        }

        return $numericResult;
    }

    private function tokenize(string $expression, float $x): array
    {
        $tokens = [];
        $length = strlen($expression);
        $position = 0;
        $previousTokenType = null;

        while ($position < $length) {
            $char = $expression[$position];

            if (ctype_space($char)) {
                $position++;
                continue;
            }

            if (ctype_digit($char) || $char === '.') {
                $number = '';

                while ($position < $length && (ctype_digit($expression[$position]) || $expression[$position] === '.')) {
                    $number .= $expression[$position];
                    $position++;
                }

                if (!is_numeric($number)) {
                    throw new InvalidArgumentException('La funcion contiene un numero invalido.');
                }

                $tokens[] = ['type' => 'number', 'value' => (float) $number];
                $previousTokenType = 'number';
                continue;
            }

            if (ctype_alpha($char) || $char === '_') {
                if ($previousTokenType === 'number' || $previousTokenType === 'close_parenthesis') {
                    throw new InvalidArgumentException('Multiplicacion implicita no permitida. Usa * (por ejemplo, 2*x).');
                }

                $word = '';

                while ($position < $length && (ctype_alpha($expression[$position]) || $expression[$position] === '_')) {
                    $word .= $expression[$position];
                    $position++;
                }

                if ($word === 'x') {
                    $tokens[] = ['type' => 'number', 'value' => $x];
                    $previousTokenType = 'number';
                    continue;
                }

                if (in_array($word, self::FUNCTIONS, true)) {
                    $tokens[] = ['type' => 'function', 'value' => $word];
                    $previousTokenType = 'function';
                    continue;
                }

                throw new InvalidArgumentException('La funcion contiene palabras o funciones no permitidas.');
            }

            if (in_array($char, self::OPERATORS, true)) {
                $tokens[] = ['type' => 'operator', 'value' => $char];
                $position++;
                $previousTokenType = 'operator';
                continue;
            }

            if ($char === '(' || $char === ')') {
                if ($char === '(' && ($previousTokenType === 'number' || $previousTokenType === 'close_parenthesis')) {
                    throw new InvalidArgumentException('Multiplicacion implicita no permitida. Usa * (por ejemplo, 2*x).');
                }

                $tokens[] = ['type' => 'parenthesis', 'value' => $char];
                $position++;
                $previousTokenType = $char === '(' ? 'open_parenthesis' : 'close_parenthesis';
                continue;
            }

            if ($char === ',') {
                $tokens[] = ['type' => 'separator', 'value' => $char];
                $position++;
                $previousTokenType = 'separator';
                continue;
            }

            throw new InvalidArgumentException('La funcion contiene caracteres no permitidos.');
        }

        return $tokens;
    }

    private function toRpn(array $tokens): array
    {
        $output = [];
        $operators = [];
        $previousType = null;

        foreach ($tokens as $token) {
            if ($token['type'] === 'number') {
                $output[] = $token;
                $previousType = 'number';
                continue;
            }

            if ($token['type'] === 'function') {
                $operators[] = $token;
                $previousType = 'function';
                continue;
            }

            if ($token['type'] === 'separator') {
                while ($operators !== [] && end($operators)['value'] !== '(') {
                    $output[] = array_pop($operators);
                }

                if ($operators === []) {
                    throw new InvalidArgumentException('La funcion contiene separadores invalidos.');
                }

                $previousType = 'separator';
                continue;
            }

            if ($token['type'] === 'parenthesis') {
                if ($token['value'] === '(') {
                    $operators[] = $token;
                    $previousType = 'open_parenthesis';
                    continue;
                }

                while ($operators !== [] && end($operators)['value'] !== '(') {
                    $output[] = array_pop($operators);
                }

                if ($operators === []) {
                    throw new InvalidArgumentException('La funcion contiene parentesis desbalanceados.');
                }

                array_pop($operators);

                if ($operators !== [] && end($operators)['type'] === 'function') {
                    $output[] = array_pop($operators);
                }

                $previousType = 'number';
                continue;
            }

            if ($token['type'] === 'operator') {
                $operator = $token['value'];

                if (($operator === '+' || $operator === '-') && ($previousType === null || in_array($previousType, ['operator', 'function', 'separator', 'open_parenthesis'], true))) {
                    $operator = 'u' . $operator;
                }

                while ($operators !== [] && $operators[array_key_last($operators)]['type'] === 'operator') {
                    $top = $operators[array_key_last($operators)]['value'];

                    if (
                        ($this->isLeftAssociative($operator) && $this->precedence($operator) <= $this->precedence($top))
                        || (!$this->isLeftAssociative($operator) && $this->precedence($operator) < $this->precedence($top))
                    ) {
                        $output[] = array_pop($operators);
                        continue;
                    }

                    break;
                }

                $operators[] = ['type' => 'operator', 'value' => $operator];
                $previousType = 'operator';
            }
        }

        while ($operators !== []) {
            $operator = array_pop($operators);

            if ($operator['type'] === 'parenthesis') {
                throw new InvalidArgumentException('La funcion contiene parentesis desbalanceados.');
            }

            $output[] = $operator;
        }

        return $output;
    }

    private function evaluateRpn(array $tokens): float
    {
        $stack = [];

        foreach ($tokens as $token) {
            if ($token['type'] === 'number') {
                $stack[] = $token['value'];
                continue;
            }

            if ($token['type'] === 'operator') {
                if ($token['value'] === 'u+' || $token['value'] === 'u-') {
                    if (count($stack) < 1) {
                        throw new InvalidArgumentException('La funcion no se pudo evaluar.');
                    }

                    $value = array_pop($stack);
                    $stack[] = $token['value'] === 'u-' ? -$value : $value;
                    continue;
                }

                if (count($stack) < 2) {
                    throw new InvalidArgumentException('La funcion no se pudo evaluar.');
                }

                $right = array_pop($stack);
                $left = array_pop($stack);

                $stack[] = match ($token['value']) {
                    '+' => $left + $right,
                    '-' => $left - $right,
                    '*' => $left * $right,
                    '/' => $right == 0.0 ? throw new RuntimeException('No se puede dividir entre cero.') : $left / $right,
                    '^' => $left ** $right,
                };

                continue;
            }

            if ($token['type'] === 'function') {
                $this->applyFunction($stack, $token['value']);
            }
        }

        if (count($stack) !== 1) {
            throw new InvalidArgumentException('La funcion no se pudo evaluar. Revisa la expresion.');
        }

        return (float) array_pop($stack);
    }

    private function applyFunction(array &$stack, string $function): void
    {
        $arity = $function === 'pow' ? 2 : 1;

        if (count($stack) < $arity) {
            throw new InvalidArgumentException('La funcion no se pudo evaluar. Revisa sus parametros.');
        }

        if ($arity === 2) {
            $right = array_pop($stack);
            $left = array_pop($stack);
            $stack[] = pow($left, $right);

            return;
        }

        $value = array_pop($stack);

        $stack[] = match ($function) {
            'sin' => sin($value),
            'cos' => cos($value),
            'tan' => tan($value),
            'sqrt' => sqrt($value),
            'abs' => abs($value),
            'log' => log($value),
            'exp' => exp($value),
        };
    }

    private function precedence(string $operator): int
    {
        return match ($operator) {
            'u+', 'u-' => 4,
            '^' => 3,
            '*', '/' => 2,
            '+', '-' => 1,
        };
    }

    private function isLeftAssociative(string $operator): bool
    {
        return $operator !== '^' && $operator !== 'u+' && $operator !== 'u-';
    }
}
