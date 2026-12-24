<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

final class RoleManagementTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Chair']);
        $this->admin->assignRole(Role::SuperAdmin->value);
    }

    private function person(string $name, string $email, Role ...$roles): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $user->syncRoles(array_map(fn (Role $r) => $r->value, $roles));

        return $user;
    }

    #[Test]
    public function when_the_roles_page_opens_then_it_lists_the_offices_but_not_super_admin_or_member(): void
    {
        $this->person('Nimal Silva', 'nimal@example.test', Role::Treasurer, Role::Member);

        $this->actingAs($this->admin)->get('/admin/roles')->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/index')
            ->where('roles', fn ($roles) => collect($roles)->pluck('name')->sort()->values()->all() === [
                'batch-representative', 'committee-member', 'content-editor', 'event-admin', 'finance-reviewer', 'membership-secretary', 'treasurer',
            ])
            ->where('roles', fn ($roles) => collect($roles)->firstWhere('name', 'treasurer')['holders'][0]['email'] === 'nimal@example.test')
            ->where('roles', fn ($roles) => collect($roles)->firstWhere('name', 'committee-member')['label'] === 'Committee member'));
    }

    #[Test]
    public function when_a_role_is_added_by_a_seeder_then_it_appears_without_code_changes(): void
    {
        RoleModel::findOrCreate('auditor', 'web');

        $this->actingAs($this->admin)->get('/admin/roles')->assertInertia(fn (Assert $page) => $page
            ->where('roles', fn ($roles) => collect($roles)->contains('name', 'auditor')));
    }

    #[Test]
    public function when_the_super_admin_searches_then_matching_accounts_are_offered(): void
    {
        $this->person('Kasun Perera', 'kasun@example.test');
        $this->person('Saman Kumara', 'saman@example.test');

        $this->actingAs($this->admin)->get('/admin/roles?search=kasun')->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->where('accounts.0.email', 'kasun@example.test'));
    }

    #[Test]
    public function when_a_person_is_given_a_role_then_they_hold_it_and_it_is_logged(): void
    {
        $kasun = $this->person('Kasun Perera', 'kasun@example.test', Role::Member);

        $this->actingAs($this->admin)->from('/admin/roles')
            ->post('/admin/roles/committee-member/users', ['user_id' => $kasun->id])
            ->assertRedirect('/admin/roles')
            ->assertSessionHas('success', 'Kasun Perera is now Committee member.');

        $this->assertTrue($kasun->fresh()->holds(Role::CommitteeMember, Role::Member));
        $this->assertTrue($kasun->fresh()->holds(Role::Member));
        $this->assertSame('role-granted', Activity::query()->where('log_name', 'security')->latest('id')->value('event'));
    }

    #[Test]
    public function when_a_role_is_taken_away_then_the_person_keeps_their_other_roles(): void
    {
        $kasun = $this->person('Kasun Perera', 'kasun@example.test', Role::Treasurer, Role::Member);

        $this->actingAs($this->admin)->from('/admin/roles')
            ->delete("/admin/roles/treasurer/users/{$kasun->id}")
            ->assertSessionHas('success', 'Kasun Perera is no longer Treasurer.');

        $this->assertFalse($kasun->fresh()->holds(Role::Treasurer));
        $this->assertTrue($kasun->fresh()->holds(Role::Member));
        $this->assertSame('role-revoked', Activity::query()->where('log_name', 'security')->latest('id')->value('event'));
    }

    #[Test]
    public function when_super_admin_or_member_is_asked_for_then_the_role_is_not_found(): void
    {
        $kasun = $this->person('Kasun Perera', 'kasun@example.test');

        $this->actingAs($this->admin)->post('/admin/roles/super-admin/users', ['user_id' => $kasun->id])->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/roles/member/users', ['user_id' => $kasun->id])->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/roles/king/users', ['user_id' => $kasun->id])->assertNotFound();

        $this->assertFalse($kasun->fresh()->holds(Role::SuperAdmin));
    }

    #[Test]
    public function when_event_admin_is_changed_here_then_it_is_refused_because_events_appoint_them(): void
    {
        $kasun = $this->person('Kasun Perera', 'kasun@example.test');

        $this->actingAs($this->admin)->from('/admin/roles')
            ->post('/admin/roles/event-admin/users', ['user_id' => $kasun->id])
            ->assertSessionHasErrors(['form' => "Event admins are appointed on each event's page."]);

        $this->assertFalse($kasun->fresh()->holds(Role::EventAdmin));
    }

    #[Test]
    public function when_the_account_does_not_exist_then_the_form_says_so(): void
    {
        $this->actingAs($this->admin)->from('/admin/roles')
            ->post('/admin/roles/treasurer/users', ['user_id' => 999])
            ->assertSessionHasErrors('user_id');
    }

    #[Test]
    public function when_someone_who_is_not_a_super_admin_tries_then_they_are_refused(): void
    {
        $treasurer = $this->person('Nimal Silva', 'nimal@example.test', Role::Treasurer);

        $this->actingAs($treasurer)->get('/admin/roles')->assertForbidden();
        $this->actingAs($treasurer)->post('/admin/roles/treasurer/users', ['user_id' => $treasurer->id])->assertForbidden();
    }
}
