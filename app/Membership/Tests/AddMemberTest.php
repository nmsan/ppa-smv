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
    public function when_the_secretary_adds_a_member_with_a_number_then_it_is_the_next_one(): void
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
    public function when_the_secretary_adds_a_member_then_the_treasurer_sees_the_fee_awaiting(): void
    {
        $this->actingAs($this->userWithRole(Role::SuperAdmin))->post('/admin/members', $this->newMember())->assertSessionHasNoErrors();

        $this->actingAs($this->userWithRole(Role::Treasurer))->get('/admin/membership/payments')
            ->assertInertia(fn ($page) => $page->where('awaiting.0.name', 'Kamal Perera'));
    }

    #[Test]
    public function when_no_number_is_given_then_the_member_waits_under_applicants(): void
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
    public function when_the_person_signs_up_later_then_they_can_claim_the_record(): void
    {
        $this->actingAs($this->userWithRole(Role::MembershipSecretary))->post('/admin/members', $this->newMember())->assertSessionHasNoErrors();
        $person = User::factory()->create();

        $this->actingAs($person)->post('/my-membership/claim', ['membership_number' => 'M-1', 'phone' => '0771234567', 'nic' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame($person->id, Member::query()->where('full_name', 'Kamal Perera')->value('user_id'));
    }

    #[Test]
    public function when_the_name_batch_or_nic_is_wrong_then_the_member_is_not_added(): void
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
    public function when_a_batch_representative_or_treasurer_adds_a_member_then_it_is_refused(): void
    {
        $this->actingAs($this->userWithRole(Role::BatchRepresentative))->post('/admin/members', $this->newMember())->assertForbidden();
        $this->actingAs($this->userWithRole(Role::Treasurer))->post('/admin/members', $this->newMember())->assertForbidden();

        $this->assertSame(0, Member::query()->count());
    }
}
