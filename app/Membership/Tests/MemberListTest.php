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

final class MemberListTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function listMember(array $attrs): Member
    {
        static $n = 0;
        $n++;

        return Member::query()->create([
            'full_name' => "Member {$n}", 'category' => 'annual', 'status' => 'active', 'source' => 'register',
            'applied_at' => now(), 'batch_key' => 2000, ...$attrs,
        ]);
    }

    private function secretary(): User
    {
        $u = User::factory()->create();
        $u->assignRole(Role::MembershipSecretary->value);

        return $u;
    }

    #[Test]
    public function pages_through_members_on_the_server_in_membership_number_order(): void
    {
        foreach (range(1, 30) as $i) {
            $this->listMember(['membership_number' => "M-{$i}"]);
        }

        $this->actingAs($this->secretary())->get('/admin/members?page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('admin/members/index')
                ->where('members.total', 30)
                ->where('members.page', 2)
                ->where('members.last_page', 2)
                ->has('members.data', 5)
                ->where('members.data.0.number', 'M-26'));
    }

    #[Test]
    public function filters_by_status_category_batch_and_country_and_searches_by_name_or_number(): void
    {
        $this->listMember(['full_name' => 'Kasun Perera', 'membership_number' => 'M-120', 'country' => 'Japan']);
        $this->listMember(['full_name' => 'Nimal Silva', 'membership_number' => 'M-121', 'status' => 'approved', 'category' => 'life', 'batch_key' => 2010]);
        $this->listMember(['full_name' => 'Sunil Fernando', 'membership_number' => 'M-5']);

        $names = fn (string $qs) => collect($this->actingAs($this->secretary())->get("/admin/members?{$qs}")->viewData('page')['props']['members']['data'])->pluck('name')->all();

        $this->assertSame(['Kasun Perera'], $names('search=kasun'));
        $this->assertSame(['Kasun Perera'], $names('search=120'));
        $this->assertSame(['Nimal Silva'], $names('status=approved'));
        $this->assertSame(['Nimal Silva'], $names('category=life&batch=2010'));
        $this->assertSame(['Kasun Perera'], $names('country=Japan'));
        $this->assertSame(['Sunil Fernando', 'Nimal Silva', 'Kasun Perera'], $names('sort=name&direction=desc'));
    }

    #[Test]
    public function shows_a_batch_representative_only_their_own_batch_whatever_batch_they_ask_for(): void
    {
        $rep = User::factory()->create();
        $rep->assignRole(Role::BatchRepresentative->value);
        $this->listMember(['user_id' => $rep->id, 'full_name' => 'Rep', 'batch_key' => 2017]);
        $this->listMember(['full_name' => 'Same batch', 'batch_key' => 2017]);
        $this->listMember(['full_name' => 'Other batch', 'batch_key' => 1990]);

        $this->actingAs($rep)->get('/admin/members?batch=1990')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lockedBatch', 2017)->where('members.total', 2));
    }

    #[Test]
    public function never_sends_the_nic_rejects_bad_filters_and_blocks_people_without_a_reviewing_role(): void
    {
        $this->listMember(['nic' => '199812345678', 'membership_number' => 'M-1']);

        $this->actingAs($this->secretary())->get('/admin/members')
            ->assertInertia(fn (AssertableInertia $p) => $p->missing('members.data.0.nic'));
        $this->actingAs($this->secretary())->get('/admin/members?per_page=5000')->assertSessionHasErrors('per_page');
        $this->actingAs(User::factory()->create())->get('/admin/members')->assertForbidden();
    }
}
