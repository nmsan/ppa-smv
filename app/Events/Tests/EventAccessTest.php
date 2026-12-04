<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\EventAccess;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Who looks after which event: one rule, like BatchAccess. */
final class EventAccessTest extends TestCase
{
    private EventAccess $access;

    private Event $dinner;

    private Event $cricket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->access = new EventAccess;
        $creator = User::factory()->create();
        $this->dinner = Event::plan('Dinner dance', CarbonImmutable::parse('2027-03-15 19:00'), null, null, null, null, $creator);
        $this->dinner->save();
        $this->cricket = Event::plan('Cricket match', CarbonImmutable::parse('2027-04-01 09:00'), null, null, null, null, $creator);
        $this->cricket->save();
    }

    private function userWith(Role ...$roles): User
    {
        $user = User::factory()->create();
        $user->syncRoles(array_map(fn (Role $r) => $r->value, $roles));

        return $user;
    }

    #[Test]
    public function when_the_user_is_the_treasurer_or_a_super_admin_then_they_manage_every_event(): void
    {
        foreach ([Role::Treasurer, Role::SuperAdmin] as $role) {
            $user = $this->userWith($role);

            $this->assertTrue($this->access->canManage($user, $this->dinner));
            $this->assertTrue($this->access->canCreateEvents($user));
            $this->assertTrue($this->access->canVoidSales($user));
            $this->assertSame(2, $this->access->eventsShownTo($user)->count());
        }
    }

    #[Test]
    public function when_the_user_is_an_event_admin_then_they_manage_only_their_events(): void
    {
        $admin = $this->userWith(Role::EventAdmin);
        $this->dinner->admins()->attach($admin->id);

        $this->assertTrue($this->access->canManage($admin, $this->dinner));
        $this->assertFalse($this->access->canManage($admin, $this->cricket));
        $this->assertFalse($this->access->canCreateEvents($admin));
        $this->assertFalse($this->access->canVoidSales($admin));
        $this->assertSame(['Dinner dance'], $this->access->eventsShownTo($admin)->pluck('name')->all());
    }

    #[Test]
    public function when_someone_is_listed_as_admin_but_has_lost_the_role_then_they_manage_nothing(): void
    {
        $user = $this->userWith(Role::Member);
        $this->dinner->admins()->attach($user->id);

        $this->assertFalse($this->access->canManage($user, $this->dinner));
        $this->assertSame(0, $this->access->eventsShownTo($user)->count());
    }

    #[Test]
    public function when_the_user_is_a_batch_representative_then_they_manage_no_events(): void
    {
        $rep = $this->userWith(Role::BatchRepresentative);

        $this->assertFalse($this->access->canManage($rep, $this->dinner));
        $this->assertFalse($this->access->canSeeEvents($rep));
    }
}
