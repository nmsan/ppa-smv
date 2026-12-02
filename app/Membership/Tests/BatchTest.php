<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Membership\Entities\Batch;
use App\Membership\UseCases\Exceptions\MembershipException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BatchTest extends TestCase
{
    #[Test]
    public function when_there_is_an_al_year_then_it_is_the_batch(): void
    {
        $this->assertSame(2017, Batch::of(2014, 2017)->key());
    }

    #[Test]
    public function when_the_pupil_left_after_ol_then_the_batch_is_three_years_on(): void
    {
        $this->assertSame(2017, Batch::of(2014, null)->key());
    }

    #[Test]
    public function when_no_year_is_given_then_it_is_refused(): void
    {
        $this->expectException(MembershipException::class);
        Batch::of(null, null);
    }

    #[Test]
    public function when_the_al_year_is_before_the_ol_year_then_it_is_refused(): void
    {
        $this->expectException(MembershipException::class);
        Batch::of(2006, 2003);
    }

    #[Test]
    public function when_a_year_is_out_of_range_then_it_is_refused(): void
    {
        $this->expectException(MembershipException::class);
        Batch::of(1820, null);
    }
}
