<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use Database\Seeders\RoleSeeder;
use PHPUnit\Framework\Attributes\Test;

final class AddMemberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /** @return array<string, mixed> */
    private function newMember(): array
    {
        return [
            'full_name' => '  Kamal   Perera ', 'email' => 'Kamal@Example.test', 'phone' => '077 123 4567', 'whatsapp' => '',
            'nic' => '851234567v', 'ol_year' => '', 'al_year' => 1985, 'country' => 'Sri Lanka', 'gender' => 'male',
            'admission_number' => '', 'category' => 'life', 'give_number' => true,
        ];
    }

    private function userWithRole(Role $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role->value);

        return $u;
    }

    #[Test]
    public function lets_the_secretary_add_a_member_with_the_next_membership_number(): void
    {
        Member::query()->create([
            'membership_number' => 'M-150', 'full_name' => 'Someone', 'category' => 'annual', 'status' => 'active',
            'source' => 'register', 'applied_at' => now(),
        ]);
        $secretary = $this->userWithRole(Role::MembershipSecretary);

        $this->actingAs($secretary)->post('/admin/members', $this->newMember())
            ->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertSessionHas('success', 'Kamal Perera is added as M-151. The treasurer can now record their fee.');

        $m = Member::query()->where('full_name', 'Kamal Perera')->sole();
        $this->assertSame('M-151', $m->membership_number);
        $this->assertSame('approved', $m->status->value);
        $this->assertSame('secretary', $m->source);
        $this->assertSame('kamal@example.test', $m->email);
        $this->assertSame('0771234567', $m->phone);
        $this->assertSame('851234567V', $m->nic);
        $this->assertSame(1985, $m->batch_key);
        $this->assertSame(1500000, $m->fee_cents);
        $this->assertSame($secretary->id, $m->approved_by);
        $this->assertNull($m->user_id);
    }

    #[Test]
    public function shows_a_member_the_secretary_added_in_the_treasurer_s_awaiting_payment_list(): void
    {
        $this->actingAs($this->userWithRole(Role::SuperAdmin))->post('/admin/members', $this->newMember())->assertSessionHasNoErrors();

        $this->actingAs($this->userWithRole(Role::Treasurer))->get('/admin/membership/payments')
            ->assertInertia(fn ($page) => $page->where('awaiting.0.name', 'Kamal Perera'));
    }

    #[Test]
    public function sends_the_member_to_applicants_when_no_number_is_given_now(): void
    {
        $this->actingAs($this->userWithRole(Role::MembershipSecretary))
            ->post('/admin/members', [...$this->newMember(), 'give_number' => false, 'nic' => '', 'category' => 'honorary'])
            ->assertSessionHasNoErrors();

        $m = Member::query()->where('full_name', 'Kamal Perera')->sole();
        $this->assertNull($m->membership_number);
        $this->assertSame('applied', $m->status->value);
        $this->assertNull($m->fee_cents);
        $this->assertNull($m->nic);
    }

    #[Test]
    public function lets_the_person_claim_the_record_later_with_their_own_account(): void
    {
        $this->actingAs($this->userWithRole(Role::MembershipSecretary))->post('/admin/members', $this->newMember())->assertSessionHasNoErrors();
        $person = User::factory()->create();

        $this->actingAs($person)->post('/my-membership/claim', ['membership_number' => 'M-1', 'phone' => '0771234567', 'nic' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame($person->id, Member::query()->where('full_name', 'Kamal Perera')->value('user_id'));
    }

    #[Test]
    public function needs_a_name_and_a_batch_year_and_refuses_a_nic_already_on_file(): void
    {
        Member::query()->create([
            'membership_number' => 'M-150', 'full_name' => 'Someone', 'nic' => '851234567V', 'nic_hash' => Member::nicHash('851234567V'),
            'category' => 'annual', 'status' => 'active', 'source' => 'register', 'applied_at' => now(),
        ]);
        $secretary = $this->userWithRole(Role::MembershipSecretary);

        $this->actingAs($secretary)->post('/admin/members', [...$this->newMember(), 'full_name' => '', 'al_year' => ''])
            ->assertSessionHasErrors(['full_name', 'ol_year', 'al_year']);
        $this->actingAs($secretary)->post('/admin/members', $this->newMember())->assertSessionHasErrors('form');

        $this->assertSame(1, Member::query()->count());
    }

    #[Test]
    public function keeps_batch_representatives_and_treasurers_from_adding_members(): void
    {
        $this->actingAs($this->userWithRole(Role::BatchRepresentative))->post('/admin/members', $this->newMember())->assertForbidden();
        $this->actingAs($this->userWithRole(Role::Treasurer))->post('/admin/members', $this->newMember())->assertForbidden();

        $this->assertSame(0, Member::query()->count());
    }
}
