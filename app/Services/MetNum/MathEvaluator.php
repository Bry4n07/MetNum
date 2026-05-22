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

    public function approximateFirstDerivative(string $expression, float $x, float $h = 0.00001): float
    {
        $forward = $this->evaluate($expression, $x + $h);
        $backward = $this->evaluate($expression, $x - $h);

        return ($forward - $backward) / (2 * $h);
    }

    public function approximateSecondDerivative(string $expression, float $x, float $h = 0.00001): float
    {
        $forward = $this->evaluate($expression, $x + $h);
        $center = $this->evaluate($expression, $x);
        $backward = $this->evaluate($expression, $x - $h);

        return ($forward - (2 * $center) + $backward) / ($h ** 2);
    }

    /**
     * Returns a symbolic derivative for simple polynomial expressions in x.
     * If expression is not a supported polynomial, returns null.
     */
    public function derivePolynomial(string $expression, int $order = 1): ?string
    {
        if ($order < 1) {
            return null;
        }

        $terms = $this->parsePolynomialTerms($expression);
        if ($terms === null) {
            return null;
        }

        $derivedTerms = $terms;
        for ($i = 0; $i < $order; $i++) {
            $derivedTerms = $this->derivePolynomialTerms($derivedTerms);
        }

        return $this->formatPolynomialTerms($derivedTerms);
    }

    private function parsePolynomialTerms(string $expression): ?array
    {
        $normalized = strtolower(str_replace(' ', '', trim($expression)));

        if ($normalized === '') {
            return null;
        }

        // Only very simple polynomial characters are allowed for symbolic derivation.
        if (!preg_match('/^[0-9x+\-*^\.]+$/', $normalized)) {
            return null;
        }

        if (str_contains($normalized, '/') || str_contains($normalized, '(') || str_contains($normalized, ')') || str_contains($normalized, ',')) {
            return null;
        }

        // Reject words/functions and unknown symbols.
        if (preg_match('/[a-wyz]/', $normalized)) {
            return null;
        }

        if ($normalized[0] !== '+' && $normalized[0] !== '-') {
            $normalized = '+' . $normalized;
        }

        preg_match_all('/[+-][^+-]+/', $normalized, $matches);
        $parts = $matches[0] ?? [];

        if ($parts === []) {
            return null;
        }

        $termsByExponent = [];

        foreach ($parts as $part) {
            $sign = $part[0] === '-' ? -1.0 : 1.0;
            $body = substr($part, 1);
            if ($body === '') {
                return null;
            }

            $coefficient = 0.0;
            $exponent = 0;

            if (preg_match('/^\d+(?:\.\d+)?$/', $body)) {
                $coefficient = $sign * (float) $body;
                $exponent = 0;
            } elseif (preg_match('/^x(?:\^(\d+))?$/', $body, $termMatch)) {
                $coefficient = $sign;
                $exponent = isset($termMatch[1]) ? (int) $termMatch[1] : 1;
            } elseif (preg_match('/^(\d+(?:\.\d+)?)\*x(?:\^(\d+))?$/', $body, $termMatch)) {
                $coefficient = $sign * (float) $termMatch[1];
                $exponent = isset($termMatch[2]) ? (int) $termMatch[2] : 1;
            } else {
                return null;
            }

            if ($exponent < 0) {
                return null;
            }

            if (!array_key_exists($exponent, $termsByExponent)) {
                $termsByExponent[$exponent] = 0.0;
            }

            $termsByExponent[$exponent] += $coefficient;
        }

        // Remove near-zero coefficients
        foreach ($termsByExponent as $exp => $coef) {
            if (abs($coef) < 1e-12) {
                unset($termsByExponent[$exp]);
            }
        }

        return $termsByExponent;
    }

    private function derivePolynomialTerms(array $termsByExponent): array
    {
        $derived = [];

        foreach ($termsByExponent as $exponent => $coefficient) {
            $exp = (int) $exponent;
            if ($exp <= 0) {
                continue;
            }

            $newExponent = $exp - 1;
            $newCoefficient = $coefficient * $exp;

            if (!array_key_exists($newExponent, $derived)) {
                $derived[$newExponent] = 0.0;
            }

            $derived[$newExponent] += $newCoefficient;
        }

        foreach ($derived as $exp => $coef) {
            if (abs($coef) < 1e-12) {
                unset($derived[$exp]);
            }
        }

        return $derived;
    }

    private function formatPolynomialTerms(array $termsByExponent): string
    {
        if ($termsByExponent === []) {
            return '0';
        }

        krsort($termsByExponent, SORT_NUMERIC);
        $segments = [];

        foreach ($termsByExponent as $exponent => $coefficient) {
            if (!is_finite($coefficient) || abs($coefficient) < 1e-12) {
                continue;
            }

            $exp = (int) $exponent;
            $absCoefficient = abs($coefficient);
            $sign = $coefficient < 0 ? '-' : '+';

            $termBody = '';
            if ($exp === 0) {
                $termBody = $this->formatPolynomialNumber($absCoefficient);
            } elseif ($exp === 1) {
                $factor = abs($absCoefficient - 1.0) < 1e-12 ? '' : ($this->formatPolynomialNumber($absCoefficient) . '*');
                $termBody = $factor . 'x';
            } else {
                $factor = abs($absCoefficient - 1.0) < 1e-12 ? '' : ($this->formatPolynomialNumber($absCoefficient) . '*');
                $termBody = $factor . 'x^' . $exp;
            }

            $segments[] = ['sign' => $sign, 'body' => $termBody];
        }

        if ($segments === []) {
            return '0';
        }

        $expression = '';
        foreach ($segments as $index => $segment) {
            if ($index === 0) {
                $expression .= $segment['sign'] === '-' ? '-'.$segment['body'] : $segment['body'];
                continue;
            }

            $expression .= $segment['sign'] === '-' ? ' - '.$segment['body'] : ' + '.$segment['body'];
        }

        return $expression;
    }

    private function formatPolynomialNumber(float $number): string
    {
        if (abs($number - round($number)) < 1e-12) {
            return (string) (int) round($number);
        }

        $formatted = rtrim(rtrim(number_format($number, 12, '.', ''), '0'), '.');
        return $formatted === '' ? '0' : $formatted;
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
