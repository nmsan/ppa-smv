<?php

declare(strict_types=1);

namespace App\Reporting\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use App\Website\Entities\Models\ContentEntry;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

final class DashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('content:import');
        $this->artisan('members:import-register', ['file' => base_path('app/Membership/Tests/fixtures/register-sample.csv')]);
    }

    private function userWith(?Role $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role->value);
        }

        return $user;
    }

    #[Test]
    public function when_a_super_admin_opens_the_dashboard_then_every_section_shows(): void
    {
        $this->actingAs($this->userWith(Role::SuperAdmin))->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('dashboard.membership.totals.members', 6)
                ->where('dashboard.membership.totals.pending', 1)
                ->where('dashboard.membership.completeness.overseas', 1)
                ->where('dashboard.membership.by_batch', fn ($rows) => collect($rows)->firstWhere('year', 2017)['count'] === 1)
                ->where('dashboard.membership.without_representative_total', 5)
                ->has('dashboard.website')
                ->has('dashboard.roles')
                ->has('dashboard.events'));
    }

    #[Test]
    public function when_a_content_editor_opens_the_dashboard_then_only_the_website_section_shows(): void
    {
        $this->actingAs($this->userWith(Role::ContentEditor))->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->has('dashboard.website')
                ->missing('dashboard.membership')
                ->missing('dashboard.roles'));
    }

    #[Test]
    public function when_a_treasurer_opens_the_dashboard_then_they_see_their_own_membership_only(): void
    {
        $user = $this->userWith(Role::Treasurer);
        Member::query()->where('membership_number', 'M-002')->update(['user_id' => $user->id]);

        $this->actingAs($user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.me.number', 'M-002')
                ->where('dashboard.me.batch', 2017)
                ->missing('dashboard.membership')
                ->missing('dashboard.website')
                ->missing('dashboard.activity'));
    }

    #[Test]
    public function when_a_batch_representative_opens_the_dashboard_then_it_covers_their_batch(): void
    {
        $rep = $this->userWith(Role::BatchRepresentative);
        Member::query()->where('membership_number', 'M-002')->update(['user_id' => $rep->id]);

        $this->actingAs($rep)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.membership.scope', 'A/L 2017 batch')
                ->where('dashboard.membership.totals.members', 1)
                ->where('dashboard.membership.without_representative', fn ($rows) => ! collect($rows)->contains('year', 2017)));
    }

    #[Test]
    public function when_content_is_edited_then_the_activity_feed_says_who(): void
    {
        $editor = $this->userWith(Role::ContentEditor);
        $goals = ContentEntry::query()->where('type', 'goals')->first();
        $this->actingAs($editor)->put('/admin/content/goals', ['data' => $goals->data]);
        $data = $goals->data;
        $data['intro'] .= ' Edited.';
        $this->put('/admin/content/goals', ['data' => $data]);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.activity.0.who', $editor->name)
            ->where('dashboard.activity.0.what', 'updated Goals and objectives'));
    }
}
