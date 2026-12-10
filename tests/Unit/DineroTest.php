<?php

namespace Tests\Unit;

use App\Services\Dinero;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DineroTest extends TestCase
{
    public function test_parses_money_and_rates_without_losing_precision(): void
    {
        $this->assertSame(12345, Dinero::parse('123.45'));
        $this->assertSame(-12345, Dinero::parse('-123,45'));
        $this->assertSame(546123456, Dinero::rate('546.123456'));
        $this->assertSame('-123.45', Dinero::format(-12345));
    }

    public function test_converts_and_rounds_half_up_with_large_intermediate_products(): void
    {
        $this->assertSame(1550, Dinero::bolivaresADolares(224719, 145000000));
        $this->assertSame(224750, Dinero::dolaresABolivares(1550, 145000000));
        $this->assertSame(1, Dinero::ratio(1, 1, 2));
        $this->assertSame(-1, Dinero::ratio(-1, 1, 2));
        $this->assertSame(9000000000000, Dinero::ratio(9000000000000, 9000000000000, 9000000000000));
    }

    public function test_rejects_fractional_cents_instead_of_silently_truncating(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Dinero::parse('1.001');
    }

    public function test_rejects_a_zero_exchange_rate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Dinero::bolivaresADolares(1000, 0);
    }
}
