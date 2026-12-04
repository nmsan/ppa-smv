<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;

final class ApplicationFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /** @return array<string, mixed> */
    private function application(): array
    {
        return [
            'full_name' => 'Kasun Perera',
            'email' => 'kasun@example.test',
            'phone' => '0771234567',
            'nic' => '199812345678',
            'ol_year' => 2014,
            'al_year' => 2017,
            'category' => 'annual',
        ];
    }

    #[Test]
    public function when_a_past_pupil_applies_then_the_nic_is_stored_encrypted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/my-membership/apply', $this->application())->assertRedirect('/my-membership');

        $row = Member::query()->firstOrFail();
        $this->assertSame('applied', $row->status->value);
        $this->assertSame(2017, $row->batch_key);
        $this->assertNotSame('199812345678', $row->getRawOriginal('nic'));
        $this->assertSame('199812345678', $row->nic);
    }

    #[Test]
    public function when_the_nic_and_phone_are_invalid_then_the_application_is_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/my-membership/apply', [...$this->application(), 'nic' => '123', 'phone' => '12345'])
            ->assertSessionHasErrors(['nic', 'phone']);
    }

    #[Test]
    public function when_the_batch_representative_approves_then_numbering_continues_from_the_register(): void
    {
        Member::query()->create([
            'membership_number' => 'M-270', 'full_name' => 'Legacy Member', 'email' => 'legacy@example.test',
            'phone' => '0770000000', 'nic' => '197012345678', 'nic_hash' => 'legacy', 'ol_year' => 1987, 'al_year' => 1990,
            'batch_key' => 1990, 'category' => 'annual', 'status' => 'active', 'applied_at' => now(),
        ]);

        $applicant = User::factory()->create();
        $this->actingAs($applicant)->post('/my-membership/apply', $this->application());
        $id = Member::query()->where('status', 'applied')->value('id');

        $rep = User::factory()->create();
        $rep->assignRole(Role::BatchRepresentative->value);
        Member::query()->create([
            'user_id' => $rep->id, 'membership_number' => 'M-100', 'full_name' => 'Rep', 'email' => 'rep@example.test',
            'phone' => '0771111111', 'nic' => '199011111111', 'nic_hash' => 'rep', 'ol_year' => 2014, 'al_year' => 2017,
            'batch_key' => 2017, 'category' => 'annual', 'status' => 'active', 'applied_at' => now(),
        ]);

        $this->actingAs($rep)->get('/admin/applicants')->assertOk();
        $this->actingAs($rep)->post("/admin/applicants/{$id}/approve")->assertRedirect();

        $this->assertSame('M-271', Member::query()->find($id)->membership_number);
    }

    #[Test]
    public function when_someone_without_a_reviewing_role_opens_applicants_then_they_are_refused(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/applicants')->assertForbidden();
    }

    #[Test]
    public function when_applicants_open_then_the_next_membership_number_shows(): void
    {
        $secretary = User::factory()->create();
        $secretary->assignRole(Role::MembershipSecretary->value);

        $this->actingAs($secretary)->get('/admin/applicants')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('nextNumber', 'M-001'));
    }
}
