<?php

namespace Tests\Unit;

use App\Services\MetNum\MathEvaluator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MathEvaluatorTest extends TestCase
{
    public function test_it_supports_basic_polynomial_expressions(): void
    {
        $evaluator = new MathEvaluator();

        $this->assertEqualsWithDelta(5.0, $evaluator->evaluate('x^2 - 4', 3.0), 1e-10);
        $this->assertEqualsWithDelta(0.0, $evaluator->evaluate('x^3 - 2*x - 5', 2.0945514815), 1e-6);
        $this->assertEqualsWithDelta(-25.285, $evaluator->evaluate('-2.5*x^2 - 6.2*x + 2.2', 2.3), 1e-10);
        $this->assertEqualsWithDelta(-1.7, $evaluator->evaluate('-2.5*x^2-6.2*x+2.2', -3.0), 1e-10);
        $this->assertEqualsWithDelta(4.6, $evaluator->evaluate('-2.5*x^2-6.2*x+2.2', -2.0), 1e-10);
        $this->assertEqualsWithDelta(2.2, $evaluator->evaluate('-2.5*x^2-6.2*x+2.2', 0.0), 1e-10);
        $this->assertEqualsWithDelta(-6.5, $evaluator->evaluate('-2.5*x^2-6.2*x+2.2', 1.0), 1e-10);
    }

    public function test_it_supports_allowed_math_functions(): void
    {
        $evaluator = new MathEvaluator();

        $this->assertEqualsWithDelta(0.0, $evaluator->evaluate('sin(x)', 0.0), 1e-10);
        $this->assertEqualsWithDelta(3.0, $evaluator->evaluate('sqrt(x)', 9.0), 1e-10);
        $this->assertEqualsWithDelta(16.0, $evaluator->evaluate('pow(x,2)', 4.0), 1e-10);
    }

    public function test_it_rejects_php_code_and_unknown_functions(): void
    {
        $evaluator = new MathEvaluator();

        $this->expectException(InvalidArgumentException::class);
        $evaluator->evaluate('phpinfo()', 1.0);
    }

    public function test_it_rejects_non_whitelisted_functions(): void
    {
        $evaluator = new MathEvaluator();

        $this->expectException(InvalidArgumentException::class);
        $evaluator->evaluate('system(x)', 1.0);
    }

    public function test_it_rejects_implicit_multiplication_like_2x(): void
    {
        $evaluator = new MathEvaluator();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Usa * (por ejemplo, 2*x).');
        $evaluator->evaluate('2x + 1', 3.0);
    }

    public function test_it_uses_clear_message_for_division_by_zero(): void
    {
        $evaluator = new MathEvaluator();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se puede dividir entre cero.');
        $evaluator->evaluate('1/(x-1)', 1.0);
    }

    public function test_it_derives_simple_polynomials_symbolically(): void
    {
        $evaluator = new MathEvaluator();

        $this->assertSame('-5*x - 6.2', $evaluator->derivePolynomial('-2.5*x^2 - 6.2*x + 2.2', 1));
        $this->assertSame('-5', $evaluator->derivePolynomial('-2.5*x^2 - 6.2*x + 2.2', 2));
        $this->assertSame('-2*x', $evaluator->derivePolynomial('-x^2+4', 1));
        $this->assertSame('-2', $evaluator->derivePolynomial('-x^2+4', 2));
        $this->assertSame('-3*x^2 + 2', $evaluator->derivePolynomial('-x^3+2*x', 1));
        $this->assertSame('-6*x', $evaluator->derivePolynomial('-x^3+2*x', 2));

        $this->assertSame('3*x^2 - 12*x + 11', $evaluator->derivePolynomial('x^3 - 6*x^2 + 11*x - 6.1', 1));
        $this->assertSame('6*x - 12', $evaluator->derivePolynomial('x^3 - 6*x^2 + 11*x - 6.1', 2));

        $this->assertSame('2*x', $evaluator->derivePolynomial('x^2 - 4', 1));
        $this->assertSame('2', $evaluator->derivePolynomial('x^2 - 4', 2));
    }

    public function test_it_returns_null_for_non_polynomial_symbolic_derivative(): void
    {
        $evaluator = new MathEvaluator();

        $this->assertNull($evaluator->derivePolynomial('sin(x)', 1));
        $this->assertNull($evaluator->derivePolynomial('pow(x,2)', 1));
    }
}
