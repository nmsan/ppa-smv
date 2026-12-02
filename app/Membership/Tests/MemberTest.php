<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Batch;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Exceptions\MembershipException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/** The rules a member record keeps, however it is written. */
final class MemberTest extends TestCase
{
    private function applicant(): Member
    {
        $member = Member::applyFor(User::factory()->create(), ' Kasun   Perera ', 'Kasun@Example.test', '0771234567', '1998 1234 5678',
            Batch::of(2014, 2017), MembershipPlan::for(MembershipCategory::Life));
        $member->save();

        return $member;
    }

    #[Test]
    public function when_someone_applies_then_they_wait_with_the_plan_fee_of_that_day(): void
    {
        $member = $this->applicant();

        $this->assertSame(MembershipStatus::Applied, $member->status);
        $this->assertSame(1500000, $member->fee_cents);
        $this->assertSame(2017, $member->batch_key);
        $this->assertSame('Kasun Perera', $member->full_name);
        $this->assertSame('kasun@example.test', $member->email);
        $this->assertNull($member->membership_number);
    }

    #[Test]
    public function when_a_record_is_saved_then_the_nic_is_encrypted_with_a_hash_for_look_ups(): void
    {
        $member = $this->applicant();

        $stored = DB::table('members')->where('id', $member->id)->first();
        $this->assertNotSame('199812345678', $stored->nic);
        $this->assertSame('199812345678', $member->fresh()->nic);
        $this->assertTrue(Member::query()->withNic('1998 1234 5678')->exists());
    }

    #[Test]
    public function when_approved_then_it_has_a_number_and_cannot_be_approved_again(): void
    {
        $member = $this->applicant();
        $secretary = User::factory()->create();

        $member->approve(MembershipNumber::fromSequence(7), $secretary);

        $this->assertSame(MembershipStatus::Approved, $member->status);
        $this->assertSame('M-007', $member->membership_number);
        $this->assertSame($secretary->id, $member->approved_by);

        $this->expectException(MembershipException::class);
        $member->approve(MembershipNumber::fromSequence(8), $secretary);
    }

    #[Test]
    public function when_approved_on_another_plan_then_the_fee_follows_that_plan(): void
    {
        $member = $this->applicant();

        $member->approve(MembershipNumber::fromSequence(1), User::factory()->create(), MembershipPlan::for(MembershipCategory::Annual));

        $this->assertSame(MembershipCategory::Annual, $member->category);
        $this->assertSame(100000, $member->fee_cents);
    }

    #[Test]
    public function when_rejected_without_a_reason_then_it_is_refused(): void
    {
        $this->expectExceptionMessage('A rejection reason is required.');

        $this->applicant()->reject('  ');
    }

    #[Test]
    public function when_a_fee_is_recorded_before_approval_then_it_is_refused(): void
    {
        $this->expectExceptionMessage('has not been approved yet');

        $this->applicant()->activate();
    }

    #[Test]
    public function when_approved_then_the_member_cannot_change_their_own_name_nic_or_batch(): void
    {
        $member = $this->applicant();
        $member->approve(MembershipNumber::fromSequence(1), User::factory()->create());

        $this->expectExceptionMessage('can only be changed by the membership secretary');
        $member->changeOwnDetails('Someone Else', null, null, null, '199812345678', Batch::of(2014, 2017), null);
    }

    #[Test]
    public function when_the_next_number_is_asked_for_then_it_follows_the_highest_issued(): void
    {
        Member::factory()->numbered('M-099')->create();
        Member::factory()->numbered('M-270')->create();
        Member::factory()->numbered('M-100')->create();

        $this->assertSame('M-271', Member::nextNumber()->value);
    }
}
