<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\EventTask;
use App\Events\Entities\TaskStatus;
use App\Events\Testing\FakeEventNotifier;
use App\Events\UseCases\AddCommitteeMemberInteractor;
use App\Events\UseCases\AssignEventTaskInteractor;
use App\Events\UseCases\ChangeCommitteeResponsibilityInteractor;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\CreateEventTaskInteractor;
use App\Events\UseCases\DeleteEventTaskInteractor;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetEventCommitteeInteractor;
use App\Events\UseCases\GetEventOverviewInteractor;
use App\Events\UseCases\ListEventTasksInteractor;
use App\Events\UseCases\ListMyEventTasksInteractor;
use App\Events\UseCases\RemoveCommitteeMemberInteractor;
use App\Events\UseCases\Requests\AssignEventTaskRequest;
use App\Events\UseCases\Requests\CommitteeMemberRequest;
use App\Events\UseCases\Requests\CommitteeResponsibilityRequest;
use App\Events\UseCases\Requests\EventTaskRequest;
use App\Events\UseCases\Requests\RemoveCommitteeMemberRequest;
use App\Events\UseCases\Requests\TaskStatusRequest;
use App\Events\UseCases\SendDueTaskNoticesInteractor;
use App\Events\UseCases\SetEventTaskStatusInteractor;
use App\Events\UseCases\UpdateMyTaskStatusInteractor;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** The members organising an event, the tasks handed out to them, and the reminders they get. */
final class EventCommitteeTest extends TestCase
{
    private Event $event;

    private User $treasurer;

    private User $admin;

    private Member $kamal;

    private Member $ayesha;

    private User $kamalLogin;

    private FakeEventNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::EventAdmin->value);
        $this->kamalLogin = User::factory()->create();

        $this->kamal = Member::factory()->create(['full_name' => 'Kamal Silva', 'email' => 'kamal@example.test', 'user_id' => $this->kamalLogin->id, 'status' => MembershipStatus::Active]);
        $this->ayesha = Member::factory()->create(['full_name' => 'Ayesha Fernando', 'email' => 'ayesha@example.test', 'status' => MembershipStatus::Active]);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->save();

        $this->notifier = new FakeEventNotifier;
        $this->app->instance(EventNotifier::class, $this->notifier);
    }

    private function add(Member $member, ?string $responsibility = null, bool $coordinator = false, ?User $by = null): EventCommitteeMember
    {
        return app(AddCommitteeMemberInteractor::class)->execute($by ?? $this->treasurer, $this->event->id, CommitteeMemberRequest::from([
            'member_id' => $member->id,
            'responsibility' => $responsibility,
            'is_coordinator' => $coordinator,
        ]));
    }

    /** @param  array<string, mixed>  $fields */
    private function task(string $title, ?EventCommitteeMember $to = null, array $fields = []): EventTask
    {
        return app(CreateEventTaskInteractor::class)->execute($this->treasurer, $this->event->id, EventTaskRequest::from([
            'title' => $title,
            'assignee_id' => $to?->id,
            ...$fields,
        ]));
    }

    #[Test]
    public function when_a_member_is_added_then_they_are_on_the_committee_without_admin_access(): void
    {
        $this->add($this->kamal, 'Food & drinks');

        $page = app(GetEventCommitteeInteractor::class)->execute($this->treasurer, $this->event->id);
        $this->assertSame('Kamal Silva', $page['committee'][0]['name']);
        $this->assertSame('Food & drinks', $page['committee'][0]['responsibility']);
        $this->assertTrue($page['committee'][0]['has_login']);
        $this->assertFalse($this->kamalLogin->fresh()->holds(Role::EventAdmin));
    }

    #[Test]
    public function when_a_member_has_no_login_then_they_can_still_be_given_tasks(): void
    {
        $row = $this->add($this->ayesha, 'Tickets');
        $this->task('Print the table plan', $row);

        $page = app(GetEventCommitteeInteractor::class)->execute($this->treasurer, $this->event->id);
        $this->assertFalse($page['committee'][0]['has_login']);
        $this->assertSame(1, $page['committee'][0]['open_tasks']);
    }

    #[Test]
    public function when_someone_is_added_twice_then_it_is_refused(): void
    {
        $this->add($this->kamal);

        $this->expectExceptionObject(EventsException::alreadyOnCommittee('Kamal Silva'));
        $this->add($this->kamal);
    }

    #[Test]
    public function when_a_former_member_is_added_then_it_is_refused(): void
    {
        $lapsed = Member::factory()->create(['status' => MembershipStatus::Lapsed]);

        $this->expectExceptionObject(EventsException::memberNotFound());
        $this->add($lapsed);
    }

    #[Test]
    public function when_a_new_coordinator_is_named_then_the_old_one_is_not_coordinator_any_more(): void
    {
        $kamal = $this->add($this->kamal, 'Coordinator', coordinator: true);
        $ayesha = $this->add($this->ayesha);

        app(ChangeCommitteeResponsibilityInteractor::class)->execute($this->treasurer, $this->event->id, $ayesha->id,
            CommitteeResponsibilityRequest::from(['responsibility' => 'Coordinator', 'is_coordinator' => true]));

        $this->assertFalse($kamal->fresh()->is_coordinator);
        $this->assertTrue($ayesha->fresh()->is_coordinator);
        $page = app(GetEventCommitteeInteractor::class)->execute($this->treasurer, $this->event->id);
        $this->assertSame('Ayesha Fernando', $page['committee'][0]['name'], 'The coordinator is listed first.');
    }

    #[Test]
    public function when_an_admin_of_another_event_adds_someone_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::notYourEvent());
        $this->add($this->kamal, by: $this->admin);
    }

    #[Test]
    public function when_the_events_own_admin_adds_someone_then_it_is_allowed(): void
    {
        $this->event->admins()->attach($this->admin->id);

        $this->add($this->kamal, by: $this->admin);

        $this->assertSame(1, $this->event->committee()->count());
    }

    #[Test]
    public function when_searching_for_someone_to_add_then_members_are_found_by_name_or_number_but_not_those_already_on(): void
    {
        $this->add($this->kamal);
        $nimal = Member::factory()->create(['full_name' => 'Nimal Silva', 'membership_number' => 'M-142', 'status' => MembershipStatus::Active]);

        $byName = app(GetEventCommitteeInteractor::class)->execute($this->treasurer, $this->event->id, 'silva');
        $byNumber = app(GetEventCommitteeInteractor::class)->execute($this->treasurer, $this->event->id, 'm142');

        $this->assertSame(['Nimal Silva'], array_column($byName['candidates'], 'name'));
        $this->assertSame([$nimal->id], array_column($byNumber['candidates'], 'id'));
    }

    #[Test]
    public function when_a_task_is_given_to_someone_then_they_are_emailed(): void
    {
        $kamal = $this->add($this->kamal, 'Food');

        $this->task('Confirm the menu', $kamal, ['due_on' => '2027-03-04']);

        $this->assertSame(['kamal@example.test'], $this->notifier->recipients());
        $this->assertSame('New task: Confirm the menu', $this->notifier->sent[0]->subject);
    }

    #[Test]
    public function when_a_task_goes_to_someone_not_on_the_committee_then_it_is_refused(): void
    {
        $other = Event::plan('Cricket 2027', CarbonImmutable::parse('2027-04-06 09:00'), null, null, null, null, $this->treasurer);
        $other->save();
        $elsewhere = EventCommitteeMember::query()->create(['event_id' => $other->id, 'member_id' => $this->kamal->id]);

        $this->expectExceptionObject(EventsException::notOnCommittee());
        $this->task('Confirm the menu', $elsewhere);
    }

    #[Test]
    public function when_a_task_is_reassigned_then_the_new_person_is_told(): void
    {
        $kamal = $this->add($this->kamal);
        $ayesha = $this->add($this->ayesha);
        $task = $this->task('Book the band', $kamal);

        app(AssignEventTaskInteractor::class)->execute($this->treasurer, $this->event->id, $task->id, AssignEventTaskRequest::from(['assignee_id' => $ayesha->id]));

        $this->assertSame(['kamal@example.test', 'ayesha@example.test'], $this->notifier->recipients());
    }

    #[Test]
    public function when_someone_leaves_the_committee_then_their_open_tasks_go_to_the_person_named_and_done_ones_stay(): void
    {
        $kamal = $this->add($this->kamal);
        $ayesha = $this->add($this->ayesha);
        $open = $this->task('Order drinks', $kamal);
        $done = $this->task('Collect quotes', $kamal);
        app(SetEventTaskStatusInteractor::class)->execute($this->treasurer, $this->event->id, $done->id, TaskStatusRequest::from(['status' => 'done']));

        $moved = app(RemoveCommitteeMemberInteractor::class)->execute($this->treasurer, $this->event->id, $kamal->id,
            RemoveCommitteeMemberRequest::from(['reassign_to' => $ayesha->id]));

        $this->assertSame(1, $moved);
        $this->assertSame($ayesha->id, $open->fresh()->assignee_id);
        $this->assertSame($kamal->id, $done->fresh()->assignee_id);
        $this->assertNotNull($kamal->fresh()->removed_at);
        $this->assertContains('ayesha@example.test', $this->notifier->recipients());
    }

    #[Test]
    public function when_someone_leaves_without_a_successor_then_their_open_tasks_have_nobody(): void
    {
        $kamal = $this->add($this->kamal);
        $open = $this->task('Order drinks', $kamal);

        app(RemoveCommitteeMemberInteractor::class)->execute($this->treasurer, $this->event->id, $kamal->id, RemoveCommitteeMemberRequest::from([]));

        $this->assertNull($open->fresh()->assignee_id);
        $this->assertSame([], app(GetEventCommitteeInteractor::class)->execute($this->treasurer, $this->event->id)['committee']);
    }

    #[Test]
    public function when_someone_removed_is_added_again_then_they_get_their_old_place_back(): void
    {
        $kamal = $this->add($this->kamal, 'Food');
        app(RemoveCommitteeMemberInteractor::class)->execute($this->treasurer, $this->event->id, $kamal->id, RemoveCommitteeMemberRequest::from([]));

        $again = $this->add($this->kamal, 'Sound');

        $this->assertSame($kamal->id, $again->id);
        $this->assertNull($again->removed_at);
        $this->assertSame('Sound', $again->responsibility);
    }

    #[Test]
    public function when_a_task_is_done_then_it_cannot_be_deleted(): void
    {
        $task = $this->task('Book the hall');
        app(SetEventTaskStatusInteractor::class)->execute($this->treasurer, $this->event->id, $task->id, TaskStatusRequest::from(['status' => 'done']));

        $this->expectExceptionObject(EventsException::doneTaskStays());
        app(DeleteEventTaskInteractor::class)->execute($this->treasurer, $this->event->id, $task->id);
    }

    #[Test]
    public function when_a_task_is_not_done_then_it_can_be_deleted(): void
    {
        $task = $this->task('Book the hall');

        app(DeleteEventTaskInteractor::class)->execute($this->treasurer, $this->event->id, $task->id);

        $this->assertNull($task->fresh());
    }

    #[Test]
    public function when_tasks_are_listed_then_they_are_grouped_by_when_they_are_due(): void
    {
        $this->task('Taste the menu', fields: ['due_on' => '2027-01-08']);
        $this->task('Confirm the menu', fields: ['due_on' => '2027-01-14']);
        $this->task('Order drinks', fields: ['due_on' => '2027-02-20']);
        $this->task('Think about decor');
        $done = $this->task('Collect quotes', fields: ['due_on' => '2027-01-05']);
        app(SetEventTaskStatusInteractor::class)->execute($this->treasurer, $this->event->id, $done->id, TaskStatusRequest::from(['status' => 'done']));

        $page = app(ListEventTasksInteractor::class)->execute($this->treasurer, $this->event->id);

        $this->assertSame(
            ['Taste the menu' => 'overdue', 'Confirm the menu' => 'this_week', 'Order drinks' => 'later', 'Think about decor' => 'no_date', 'Collect quotes' => 'done'],
            array_column($page['tasks'], 'group', 'title'),
        );
        $this->assertSame(['done' => 1, 'total' => 5], $page['progress']);
        $this->assertTrue($page['tasks'][0]['overdue']);
    }

    #[Test]
    public function when_a_member_has_tasks_then_they_see_them_on_their_page_and_can_tick_them_off(): void
    {
        $kamal = $this->add($this->kamal, 'Food & drinks');
        $this->add($this->ayesha, 'Coordinator', coordinator: true);
        $task = $this->task('Confirm the menu', $kamal);

        $mine = app(ListMyEventTasksInteractor::class)->execute($this->kamal->id);
        $this->assertSame('Dinner dance 2027', $mine[0]['event']['name']);
        $this->assertSame('Ayesha Fernando', $mine[0]['coordinator']);
        $this->assertSame(1, $mine[0]['open']);

        app(UpdateMyTaskStatusInteractor::class)->execute($this->kamalLogin, $task->id, TaskStatusRequest::from(['status' => 'done']));

        $task->refresh();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame($this->kamalLogin->id, $task->done_by);
    }

    #[Test]
    public function when_a_member_ticks_a_task_by_mistake_then_undo_reopens_it(): void
    {
        $task = $this->task('Confirm the menu', $this->add($this->kamal));
        app(UpdateMyTaskStatusInteractor::class)->execute($this->kamalLogin, $task->id, TaskStatusRequest::from(['status' => 'done']));

        app(UpdateMyTaskStatusInteractor::class)->execute($this->kamalLogin, $task->id, TaskStatusRequest::from(['status' => 'to_do']));

        $task->refresh();
        $this->assertSame(TaskStatus::ToDo, $task->status);
        $this->assertNull($task->done_at);
    }

    #[Test]
    public function when_a_member_tries_someone_elses_task_then_it_is_refused(): void
    {
        $task = $this->task('Print tickets', $this->add($this->ayesha));

        $this->expectExceptionObject(EventsException::notYourTask());
        app(UpdateMyTaskStatusInteractor::class)->execute($this->kamalLogin, $task->id, TaskStatusRequest::from(['status' => 'done']));
    }

    #[Test]
    public function when_the_event_is_over_then_the_committee_is_a_record_and_cannot_change(): void
    {
        $this->event->status = EventStatus::Held;
        $this->event->save();

        $this->expectExceptionObject(EventsException::eventIsOver('held'));
        $this->add($this->kamal);
    }

    #[Test]
    public function when_reminders_run_then_due_tomorrow_and_overdue_tasks_are_sent_once(): void
    {
        $kamal = $this->add($this->kamal);
        $this->task('Confirm the menu', $kamal, ['due_on' => '2027-01-11']);
        $this->task('Taste the menu', $kamal, ['due_on' => '2027-01-08']);
        $this->task('Order drinks', $kamal, ['due_on' => '2027-02-20']);
        $this->notifier->sent = [];

        app(SendDueTaskNoticesInteractor::class)->execute();
        app(SendDueTaskNoticesInteractor::class)->execute();

        $this->assertEqualsCanonicalizing(
            ['Due tomorrow: Confirm the menu', 'Overdue: Taste the menu'],
            array_map(fn ($n) => $n->subject, $this->notifier->sent),
        );
    }

    #[Test]
    public function when_task_notices_go_out_then_the_overview_shows_only_notices_about_the_event(): void
    {
        $this->task('Taste the menu', $this->add($this->kamal), ['due_on' => '2027-01-08']);

        $overview = app(GetEventOverviewInteractor::class)->execute($this->treasurer, $this->event->id);

        $this->assertSame(1, EventNotice::query()->where('kind', EventNotice::TASK_ASSIGNED)->count());
        $this->assertSame([], $overview['notices']);
        $this->assertSame('1 overdue task', $overview['needs'][array_search('overdue_tasks', array_column($overview['needs'], 'key'), true)]['title']);
    }
}
