<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPayment;
use App\Membership\Entities\Models\MembershipPlan;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

final class MembershipFeesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->artisan('content:import');

        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->secretary = User::factory()->create();
        $this->secretary->assignRole(Role::MembershipSecretary->value);
    }

    private function requestMembership(string $category, string $nic = '199812345678'): string
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/my-membership/apply', [
            'full_name' => 'Kasun Perera', 'email' => 'kasun@example.test', 'phone' => '0771234567', 'nic' => $nic,
            'al_year' => 2017, 'category' => $category,
        ])->assertSessionHasNoErrors();

        // By account, not by time: two requests in the same second would otherwise be ambiguous.
        return Member::query()->where('user_id', $user->id)->value('id');
    }

    #[Test]
    public function starts_with_the_annual_and_life_fees_the_membership_page_already_showed(): void
    {
        $this->assertSame(['annual' => 100000, 'life' => 1500000], MembershipPlan::query()->orderBy('position')->pluck('fee_cents', 'category')->all());
    }

    #[Test]
    public function shows_the_treasurer_s_plans_on_the_public_membership_page(): void
    {
        $this->get('/membership')->assertInertia(fn (Assert $page) => $page
            ->has('plans', 2)
            ->where('plans.0.category', 'annual')
            ->where('plans.0.feeCents', 100000)
            ->where('plans.1.recurring', false));
    }

    #[Test]
    public function keeps_the_fee_agreed_when_someone_asks_for_life_membership(): void
    {
        $id = $this->requestMembership('life');

        $row = Member::query()->find($id);
        $this->assertSame('life', $row->category->value);
        $this->assertSame(1500000, $row->fee_cents);
        $this->assertSame('applied', $row->status->value);
    }

    #[Test]
    public function needs_a_plan_to_be_chosen(): void
    {
        $this->actingAs(User::factory()->create())->post('/my-membership/apply', [
            'full_name' => 'Kasun Perera', 'email' => 'kasun@example.test', 'phone' => '0771234567', 'nic' => '199812345678', 'al_year' => 2017,
        ])->assertSessionHasErrors('category');
    }

    #[Test]
    public function lets_the_treasurer_change_a_fee_without_changing_requests_already_made(): void
    {
        $before = $this->requestMembership('annual');

        $this->actingAs($this->treasurer)->put('/admin/membership/plans/annual', [
            'name' => 'Annual member', 'name_si' => 'ස්ථිර සාමාජික', 'fee' => '1500', 'active' => true,
        ])->assertSessionHasNoErrors();

        $after = $this->requestMembership('annual', '200012345678');

        $this->assertSame(100000, Member::query()->find($before)->fee_cents);
        $this->assertSame(150000, Member::query()->find($after)->fee_cents);
    }

    #[Test]
    public function stops_requests_for_a_plan_the_treasurer_has_switched_off_and_hides_it_from_the_public(): void
    {
        $this->actingAs($this->treasurer)->put('/admin/membership/plans/life', [
            'name' => 'Life member', 'fee' => '15000', 'active' => false,
        ])->assertSessionHasNoErrors();

        $this->get('/membership')->assertInertia(fn (Assert $page) => $page->has('plans', 1));

        $this->actingAs(User::factory()->create())->post('/my-membership/apply', [
            'full_name' => 'Kasun Perera', 'email' => 'kasun@example.test', 'phone' => '0771234567', 'nic' => '199812345678',
            'al_year' => 2017, 'category' => 'life',
        ])->assertSessionHasErrors('form');
    }

    #[Test]
    public function lets_the_committee_approve_a_life_request_as_annual_with_the_annual_fee(): void
    {
        $id = $this->requestMembership('life');

        $this->actingAs($this->secretary)->post("/admin/applicants/{$id}/approve", ['category' => 'annual'])->assertSessionHasNoErrors();

        $row = Member::query()->find($id);
        $this->assertSame('approved', $row->status->value);
        $this->assertSame('annual', $row->category->value);
        $this->assertSame(100000, $row->fee_cents);
    }

    #[Test]
    public function lists_approved_members_waiting_for_an_office_bearer_to_collect_the_fee(): void
    {
        $id = $this->requestMembership('annual');
        $this->actingAs($this->secretary)->post("/admin/applicants/{$id}/approve");

        $this->actingAs($this->treasurer)->get('/admin/membership/payments')->assertInertia(fn (Assert $page) => $page
            ->has('awaiting', 1)
            ->where('awaiting.0.id', $id)
            ->where('awaiting.0.fee_cents', 100000)
            ->has('channels', 4));
    }

    #[Test]
    public function makes_the_membership_active_when_the_treasurer_records_the_collected_fee(): void
    {
        $id = $this->requestMembership('annual');
        $this->actingAs($this->secretary)->post("/admin/applicants/{$id}/approve");

        $this->actingAs($this->treasurer)->post("/admin/membership/payments/{$id}", [
            'amount' => '1000', 'channel' => 'bank_transfer', 'received_on' => now()->toDateString(), 'reference' => 'BOC slip 4471',
        ])->assertSessionHasNoErrors();

        $payment = MembershipPayment::query()->sole();
        $this->assertSame('active', Member::query()->find($id)->status->value);
        $this->assertSame(100000, $payment->amount_cents);
        $this->assertSame('bank_transfer', $payment->channel->value);
        $this->assertSame($this->treasurer->id, $payment->recorded_by);

        $this->get('/admin/membership/payments')->assertInertia(fn (Assert $page) => $page->has('awaiting', 0)->has('recent', 1));
    }

    #[Test]
    public function refuses_a_payment_before_the_request_is_approved(): void
    {
        $id = $this->requestMembership('annual');

        $this->actingAs($this->treasurer)->post("/admin/membership/payments/{$id}", [
            'amount' => '1000', 'channel' => 'cash', 'received_on' => now()->toDateString(),
        ])->assertSessionHasErrors('form');

        $this->assertSame(0, MembershipPayment::query()->count());
    }

    #[Test]
    public function refuses_a_payment_dated_in_the_future(): void
    {
        $id = $this->requestMembership('annual');
        $this->actingAs($this->secretary)->post("/admin/applicants/{$id}/approve");

        $this->actingAs($this->treasurer)->post("/admin/membership/payments/{$id}", [
            'amount' => '1000', 'channel' => 'cash', 'received_on' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('received_on');
    }

    #[Test]
    public function keeps_fees_and_payments_to_the_treasurer(): void
    {
        $this->actingAs($this->secretary)->get('/admin/membership/plans')->assertForbidden();
        $this->actingAs($this->secretary)->get('/admin/membership/payments')->assertForbidden();
        $this->actingAs($this->secretary)->put('/admin/membership/plans/annual', ['name' => 'X', 'fee' => '1', 'active' => true])->assertForbidden();
    }
}
