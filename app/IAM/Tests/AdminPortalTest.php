<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class AdminPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function accountFor(?Role $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role->value);
        }

        return $user;
    }

    /** @return array<string, list<mixed>> */
    public static function when_someone_without_an_office_opens_the_dashboard_then_they_go_to_my_membership_cases(): array
    {
        return [
            'applicant without a role' => [null],
            'member' => [Role::Member],
            'committee member' => [Role::CommitteeMember],
        ];
    }

    #[Test]
    #[DataProvider('when_someone_without_an_office_opens_the_dashboard_then_they_go_to_my_membership_cases')]
    public function when_someone_without_an_office_opens_the_dashboard_then_they_go_to_my_membership(?Role $role): void
    {
        $this->actingAs($this->accountFor($role))
            ->get('/dashboard')
            ->assertRedirect(route('my-membership', absolute: false));
    }

    /** @return array<string, list<mixed>> */
    public static function when_an_office_bearer_opens_the_dashboard_then_it_opens_cases(): array
    {
        return array_combine(Role::adminPortalNames(), array_map(fn (Role $role) => [$role], Role::adminPortal()));
    }

    #[Test]
    #[DataProvider('when_an_office_bearer_opens_the_dashboard_then_it_opens_cases')]
    public function when_an_office_bearer_opens_the_dashboard_then_it_opens(Role $role): void
    {
        $this->actingAs($this->accountFor($role))->get('/dashboard')->assertOk();
    }

    #[Test]
    public function when_a_member_signs_in_then_they_land_on_my_membership(): void
    {
        $user = $this->accountFor(Role::Member);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get('/dashboard')->assertRedirect(route('my-membership', absolute: false));
        $this->get('/my-membership')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('member/my-membership')
            ->where('auth.adminPortal', false));
    }

    #[Test]
    public function when_a_member_opens_admin_pages_then_they_are_refused(): void
    {
        $this->actingAs($this->accountFor(Role::Member))->get('/admin/members')->assertForbidden();
    }

    #[Test]
    public function when_a_page_is_shown_then_it_knows_whether_to_offer_the_admin_portal(): void
    {
        $this->actingAs($this->accountFor(Role::Treasurer))
            ->get('/my-membership')
            ->assertInertia(fn (Assert $page) => $page->where('auth.adminPortal', true));
    }

    /** @return array<string, list<mixed>> */
    public static function when_a_member_opens_settings_then_they_open_cases(): array
    {
        return ['profile' => ['/settings/profile'], 'password' => ['/settings/password']];
    }

    #[Test]
    #[DataProvider('when_a_member_opens_settings_then_they_open_cases')]
    public function when_a_member_opens_settings_then_they_open(string $url): void
    {
        $this->actingAs($this->accountFor(Role::Member))->get($url)->assertOk();
    }
}
