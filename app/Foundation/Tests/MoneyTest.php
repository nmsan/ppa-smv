<?php

declare(strict_types=1);

namespace App\Foundation\Tests;

use App\Foundation\Entities\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    #[Test]
    public function stores_rupees_as_cents(): void
    {
        $this->assertSame(100000, Money::fromRupees(1000)->cents);
    }

    #[Test]
    public function adds_and_subtracts_without_rounding_errors(): void
    {
        $total = Money::fromCents(10)->add(Money::fromCents(20));

        $this->assertTrue($total->equals(Money::fromCents(30)));
        $this->assertSame(0, $total->subtract(Money::fromCents(30))->cents);
    }

    #[Test]
    public function formats_as_sri_lankan_rupees(): void
    {
        $this->assertSame('Rs. 1,000.00', Money::fromRupees(1000)->format());
        $this->assertSame('-Rs. 250.00', Money::fromRupees(250)->negate()->format());
    }
}
