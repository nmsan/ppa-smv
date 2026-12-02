<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use Database\Seeders\RoleSeeder;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;

final class EditMemberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /** @return array<string, mixed> */
    private function changes(): array
    {
        return [
            'full_name' => '  New   Name ', 'email' => 'New@Example.test', 'phone' => '077 999 8888', 'whatsapp' => '',
            'nic' => '', 'ol_year' => 2015, 'al_year' => 2018, 'country' => 'Japan', 'gender' => 'male',
            'admission_number' => 'A-12', 'category' => 'annual',
        ];
    }

    private function editableMember(array $attrs = []): Member
    {
        return Member::query()->create([
            'membership_number' => 'M-150', 'full_name' => 'Old Name', 'email' => 'old@example.test', 'phone' => '0771234567',
            'nic' => '199812345678', 'nic_hash' => Member::nicHash('199812345678'), 'ol_year' => 2014, 'al_year' => 2017,
            'batch_key' => 2017, 'category' => 'annual', 'status' => 'active', 'source' => 'register', 'applied_at' => now(), ...$attrs,
        ]);
    }

    private function withRole(Role $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role->value);

        return $u;
    }

    #[Test]
    public function when_the_secretary_corrects_a_locked_record_without_a_nic_then_the_nic_is_kept(): void
    {
        $m = $this->editableMember();

        $this->actingAs($this->withRole(Role::MembershipSecretary))->put("/admin/members/{$m->id}", $this->changes())->assertSessionHasNoErrors()->assertRedirect();

        $m->refresh();
        $this->assertSame('New Name', $m->full_name);
        $this->assertSame('new@example.test', $m->email);
        $this->assertSame('0779998888', $m->phone);
        $this->assertSame(2018, $m->batch_key);
        $this->assertSame('Japan', $m->country);
        $this->assertSame('A-12', $m->admission_number);
        $this->assertSame('199812345678', $m->nic);
        $this->assertSame('active', $m->status->value);
        $this->assertSame('M-150', $m->membership_number);

        $log = Activity::query()->where('log_name', 'members')->latest('id')->first();
        $this->assertArrayHasKey('full_name', $log->attribute_changes['attributes']);
        $this->assertArrayNotHasKey('nic', $log->attribute_changes['attributes']);
        $this->assertArrayNotHasKey('nic_hash', $log->attribute_changes['attributes']);
    }

    #[Test]
    public function when_the_nic_is_replaced_or_removed_then_someone_elses_is_refused(): void
    {
        $m = $this->editableMember();
        $this->editableMember(['membership_number' => 'M-151', 'nic' => '200012345678', 'nic_hash' => Member::nicHash('200012345678')]);
        $secretary = $this->withRole(Role::MembershipSecretary);

        $this->actingAs($secretary)->put("/admin/members/{$m->id}", [...$this->changes(), 'nic' => '200012345678'])->assertSessionHasErrors('form');

        $this->actingAs($secretary)->put("/admin/members/{$m->id}", [...$this->changes(), 'nic' => '851234567v'])->assertSessionHasNoErrors();
        $this->assertSame('851234567V', $m->refresh()->nic);

        $this->actingAs($secretary)->put("/admin/members/{$m->id}", [...$this->changes(), 'clear_nic' => true])->assertSessionHasNoErrors();
        $this->assertNull($m->refresh()->nic);
        $this->assertNull($m->nic_hash);
    }

    #[Test]
    public function when_the_plan_changes_then_the_fee_follows_the_new_plan(): void
    {
        $m = $this->editableMember(['fee_cents' => 100000]);

        $this->actingAs($this->withRole(Role::SuperAdmin))->put("/admin/members/{$m->id}", [...$this->changes(), 'category' => 'life'])->assertSessionHasNoErrors();
        $this->assertSame('life', $m->refresh()->category->value);
        $this->assertSame(1500000, $m->fee_cents);

        $this->actingAs($this->withRole(Role::SuperAdmin))->put("/admin/members/{$m->id}", [...$this->changes(), 'category' => 'honorary'])->assertSessionHasNoErrors();
        $this->assertSame('honorary', $m->refresh()->category->value);
        $this->assertNull($m->fee_cents);
    }

    #[Test]
    public function when_the_edit_form_opens_then_it_has_everything_but_the_nic(): void
    {
        $m = $this->editableMember();

        $this->actingAs($this->withRole(Role::MembershipSecretary))->getJson("/admin/members/{$m->id}")
            ->assertOk()
            ->assertJson(['full_name' => 'Old Name', 'has_nic' => true, 'al_year' => 2017])
            ->assertJsonMissingPath('nic');
    }

    #[Test]
    public function when_input_is_invalid_or_the_editor_is_not_the_secretary_then_it_is_refused(): void
    {
        $m = $this->editableMember();

        $this->actingAs($this->withRole(Role::MembershipSecretary))->put("/admin/members/{$m->id}", [...$this->changes(), 'full_name' => '', 'phone' => '12'])
            ->assertSessionHasErrors(['full_name', 'phone']);
        $this->actingAs($this->withRole(Role::MembershipSecretary))->put("/admin/members/{$m->id}", [...$this->changes(), 'ol_year' => 2010, 'al_year' => 2018])
            ->assertSessionHasErrors('form');

        $this->actingAs($this->withRole(Role::BatchRepresentative))->put("/admin/members/{$m->id}", $this->changes())->assertForbidden();
        $this->actingAs($this->withRole(Role::Treasurer))->put("/admin/members/{$m->id}", $this->changes())->assertForbidden();
        $this->assertSame('Old Name', $m->refresh()->full_name);
    }
}
