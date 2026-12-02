<?php

declare(strict_types=1);

namespace App\Fundraising\Tests;

use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** The ledger rules: lines are only ever added or voided. */
final class ContributionTest extends TestCase
{
    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-25 10:00');
        $this->treasurer = User::factory()->create();
    }

    private function line(int $rupees, ?string $date = '2026-11-20'): Contribution
    {
        $line = Contribution::record(Supporter::factory()->create(), ContributionType::Donation, null, Money::fromRupees($rupees),
            $date ? CarbonImmutable::parse($date) : null, ' R-1 ', '  ', $this->treasurer);
        $line->save();

        return $line;
    }

    #[Test]
    public function when_a_positive_amount_is_recorded_then_it_is_kept_in_cents(): void
    {
        $line = $this->line(25000);

        $this->assertSame(2500000, $line->fresh()->amount_cents);
        $this->assertSame('R-1', $line->reference);
        $this->assertNull($line->note);
    }

    #[Test]
    public function when_the_amount_is_zero_then_it_is_refused(): void
    {
        $this->expectExceptionObject(FundraisingException::amountMustBePositive());
        $this->line(0);
    }

    #[Test]
    public function when_the_date_is_in_the_future_then_it_is_refused(): void
    {
        $this->expectExceptionObject(FundraisingException::receivedInFuture());
        $this->line(1000, '2026-12-01');
    }

    #[Test]
    public function when_voided_with_a_reason_then_it_stops_counting(): void
    {
        $line = $this->line(1000);

        $line->void(' Entered twice ', $this->treasurer);
        $line->save();

        $this->assertSame('Entered twice', $line->fresh()->void_reason);
        $this->assertFalse(Contribution::query()->counting()->exists());
    }

    #[Test]
    public function when_voided_twice_then_it_is_refused(): void
    {
        $line = $this->line(1000);
        $line->void('Entered twice', $this->treasurer);
        $line->save();

        $this->expectExceptionObject(FundraisingException::alreadyVoided());
        $line->void('Again', $this->treasurer);
    }

    #[Test]
    public function when_voided_without_a_reason_then_it_is_refused(): void
    {
        $this->expectExceptionObject(FundraisingException::voidNeedsReason());
        $this->line(1000)->void('  ', $this->treasurer);
    }

    #[Test]
    public function when_a_recorded_amount_is_edited_then_it_is_refused(): void
    {
        $line = $this->line(1000);

        $this->expectExceptionObject(FundraisingException::ledgerIsAppendOnly());
        $line->update(['amount_cents' => 1]);
    }

    #[Test]
    public function when_a_line_is_deleted_then_it_is_refused(): void
    {
        $this->expectExceptionObject(FundraisingException::ledgerIsAppendOnly());
        $this->line(1000)->delete();
    }
}
