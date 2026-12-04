<?php

declare(strict_types=1);

namespace App\Fundraising\Tests;

use App\Foundation\Testing\TestCase;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\Entities\SupporterKind;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Membership\Entities\Models\Member;
use PHPUnit\Framework\Attributes\Test;

final class SupporterTest extends TestCase
{
    #[Test]
    public function when_an_account_is_saved_then_its_details_are_tidied(): void
    {
        $supporter = Supporter::open('  Lanka   Hardware ', SupporterKind::Business, ['email' => ' Info@Lanka.LK ', 'phone' => ' ', 'notes' => '']);
        $supporter->save();

        $this->assertSame('Lanka Hardware', $supporter->name);
        $this->assertSame('info@lanka.lk', $supporter->email);
        $this->assertNull($supporter->phone);
        $this->assertNull($supporter->notes);
        $this->assertTrue(Supporter::query()->named('lanka hardware')->exists());
    }

    #[Test]
    public function when_an_account_has_no_name_then_it_is_refused(): void
    {
        $this->expectExceptionObject(FundraisingException::supporterNeedsName());
        Supporter::open('  ', SupporterKind::Business)->save();
    }

    #[Test]
    public function when_opened_for_a_member_then_it_is_an_individual_named_after_them(): void
    {
        $member = Member::factory()->inBatch(2017)->create(['full_name' => 'Kasun Perera']);

        $supporter = Supporter::open(null, SupporterKind::Business, [], $member);
        $supporter->save();

        $this->assertSame('Kasun Perera', $supporter->name);
        $this->assertSame(SupporterKind::Individual, $supporter->kind);
        $this->assertSame('A/L 2017', $supporter->noteShown());
    }

    #[Test]
    public function when_a_linked_account_becomes_a_business_then_it_is_unlinked(): void
    {
        $supporter = Supporter::factory()->memberOf(Member::factory()->create())->create();

        $supporter->changeDetails($supporter->name, SupporterKind::Business, []);
        $supporter->save();

        $this->assertNull($supporter->fresh()->member_id);
    }

    #[Test]
    public function when_a_business_is_linked_to_a_member_directly_then_it_is_refused(): void
    {
        $this->expectExceptionObject(FundraisingException::onlyIndividualsLink());
        Supporter::factory()->create(['member_id' => Member::factory()->create()->id]);
    }
}
