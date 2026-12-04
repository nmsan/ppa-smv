<?php

declare(strict_types=1);

namespace App\Fundraising\Tests;

use App\Foundation\Testing\TestCase;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class SupporterAccountsTest extends TestCase
{
    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('content:import');
        $this->artisan('members:import-register', ['file' => base_path('app/Membership/Tests/fixtures/register-sample.csv')]);
        $this->treasurer = User::factory()->create(['name' => 'Mangala Treasurer']);
        $this->treasurer->assignRole(Role::Treasurer->value);
    }

    private function newSupporter(array $data = []): Supporter
    {
        $data += ['name' => 'Lanka Hardware', 'kind' => 'business', 'show_publicly' => true];
        $this->actingAs($this->treasurer)->post('/admin/supporters', $data);

        // Created through a membership number, the name comes from the member.
        return $data['name'] !== ''
            ? Supporter::query()->where('name', $data['name'])->firstOrFail()
            : Supporter::query()->whereNotNull('member_id')->orderByDesc('id')->firstOrFail();
    }

    private function give(Supporter $s, array $data): void
    {
        $this->post("/admin/supporters/{$s->id}/contributions", $data + ['type' => 'sponsorship', 'received_on' => '2026-03-01', 'event_id' => '']);
    }

    #[Test]
    public function when_a_sponsor_gives_to_several_events_then_the_account_and_public_page_add_it_up(): void
    {
        $s = $this->newSupporter();
        $this->give($s, ['amount' => '100,000', 'event_id' => 'new', 'new_event' => 'Wayo with Sena 2026']);
        $event = FundraisingEvent::query()->where('name', 'Wayo with Sena 2026')->firstOrFail();
        $this->give($s, ['amount' => '25000.50', 'event_id' => 'new', 'new_event' => 'Cricket Trophy 2026', 'received_on' => '2026-06-01']);
        $this->give($s, ['amount' => 'Rs. 50,000', 'event_id' => $event->id, 'received_on' => '2026-07-01']);

        $this->get("/admin/supporters/{$s->id}")->assertInertia(fn (Assert $page) => $page
            ->where('account.total_cents', 17500050)
            ->where('account.by_event.0.name', 'Wayo with Sena 2026')
            ->where('account.by_event.0.count', 2));

        $this->get('/projects/sponsors')->assertInertia(fn (Assert $page) => $page
            ->where('sponsors.0.name', 'Lanka Hardware')
            ->where('sponsors.0.total_cents', 17500050)
            ->has('sponsors.0.events', 2));
    }

    #[Test]
    public function when_someone_sponsors_and_donates_then_each_shows_on_its_own_public_page(): void
    {
        $s = $this->newSupporter(['name' => 'Well Wisher', 'kind' => 'individual']);
        $this->give($s, ['amount' => '10,000', 'type' => 'sponsorship']);
        $this->give($s, ['amount' => '4,000', 'type' => 'donation']);

        $this->get('/projects/sponsors')->assertInertia(fn (Assert $page) => $page->where('sponsors.0.total_cents', 1000000));
        $this->get('/projects/donors')->assertInertia(fn (Assert $page) => $page->where('donors.0.total_cents', 400000)->where('donors.0.events.0.name', 'General donation'));
    }

    #[Test]
    public function when_an_account_is_opened_with_a_membership_number_then_the_batch_and_giving_show(): void
    {
        $member = Member::query()->where('membership_number', 'M-002')->firstOrFail();
        $user = User::factory()->create();
        $member->update(['user_id' => $user->id]);

        $s = $this->newSupporter(['name' => '', 'kind' => 'individual', 'membership_number' => 'm-2']);
        $this->assertSame($member->id, $s->member_id);
        $this->assertSame('Test Person Two', $s->name);
        $this->give($s, ['amount' => '100,000', 'type' => 'donation']);

        $this->get('/projects/donors')->assertInertia(fn (Assert $page) => $page->where('donors.0.note', 'A/L 2017'));
        $this->actingAs($user)->get('/my-membership')->assertInertia(fn (Assert $page) => $page->where('giving.donation_cents', 10000000)->where('giving.count', 1));
    }

    #[Test]
    public function when_a_member_already_has_an_account_then_another_cannot_link_to_them(): void
    {
        $s = $this->newSupporter(['name' => 'Kasun', 'kind' => 'individual']);
        $this->put("/admin/supporters/{$s->id}/member", ['membership_number' => 'M-002'])->assertSessionHasNoErrors();
        $this->assertNotNull($s->fresh()->member_id);

        $other = $this->newSupporter(['name' => 'Someone Else', 'kind' => 'individual']);
        $this->put("/admin/supporters/{$other->id}/member", ['membership_number' => 'M-002'])->assertSessionHasErrors('form');
        $this->post('/admin/supporters', ['name' => '', 'kind' => 'individual', 'membership_number' => 'M-002'])->assertSessionHasErrors('form');
        $this->put("/admin/supporters/{$s->id}/member", ['membership_number' => 'M-999'])->assertSessionHasErrors('form');

        $this->put("/admin/supporters/{$s->id}/member", ['membership_number' => null]);
        $this->assertNull($s->fresh()->member_id);
    }

    #[Test]
    public function when_a_contribution_is_voided_then_it_stops_counting_but_stays_in_the_history(): void
    {
        $s = $this->newSupporter();
        $this->give($s, ['amount' => '10,000']);
        $this->give($s, ['amount' => '10,000']);
        $duplicate = Contribution::query()->latest('id')->first();

        $this->post("/admin/supporters/contributions/{$duplicate->id}/void", ['reason' => 'Entered twice'])->assertSessionHasNoErrors();

        $this->get("/admin/supporters/{$s->id}")->assertInertia(fn (Assert $page) => $page
            ->where('account.total_cents', 1000000)
            ->has('account.contributions', 2));
        $this->post("/admin/supporters/contributions/{$duplicate->id}/void", ['reason' => 'Again'])->assertSessionHasErrors('form');
    }

    #[Test]
    public function when_the_amount_is_unreadable_or_the_date_is_in_the_future_then_nothing_is_recorded(): void
    {
        $s = $this->newSupporter();
        $this->give($s, ['amount' => 'about 10k']);
        $this->assertNotNull(session('errors')?->get('amount'));
        $this->give($s, ['amount' => '10,000', 'received_on' => now()->addDays(3)->toDateString()]);
        $this->assertSame(0, Contribution::query()->count());
    }

    #[Test]
    public function when_the_name_is_already_taken_then_no_second_supporter_is_made(): void
    {
        $this->newSupporter();
        $this->post('/admin/supporters', ['name' => 'lanka hardware', 'kind' => 'business'])->assertSessionHasErrors('form');
        $this->assertSame(1, Supporter::query()->count());
    }

    #[Test]
    public function when_a_supporter_is_hidden_then_only_the_public_pages_leave_them_out(): void
    {
        $s = $this->newSupporter(['name' => 'Quiet Donor', 'kind' => 'individual']);
        $this->give($s, ['amount' => '5,000', 'type' => 'donation']);
        $this->put("/admin/supporters/{$s->id}", ['name' => 'Quiet Donor', 'kind' => 'individual', 'show_publicly' => false]);

        $this->get('/projects/donors')->assertInertia(fn (Assert $page) => $page->where('donors', fn ($rows) => ! collect($rows)->contains('name', 'Quiet Donor')));
        $this->get('/admin/supporters')->assertInertia(fn (Assert $page) => $page->where('supporters.0.name', 'Quiet Donor'));
    }

    /** @return array<string, list<mixed>> */
    public static function when_someone_opens_supporter_accounts_then_only_the_treasurer_and_super_admins_get_in_cases(): array
    {
        return [
            'treasurer' => [Role::Treasurer, 200],
            'super admin' => [Role::SuperAdmin, 200],
            'content editor' => [Role::ContentEditor, 403],
            'secretary' => [Role::MembershipSecretary, 403],
            'member' => [Role::Member, 403],
        ];
    }

    #[Test]
    #[DataProvider('when_someone_opens_supporter_accounts_then_only_the_treasurer_and_super_admins_get_in_cases')]
    public function when_someone_opens_supporter_accounts_then_only_the_treasurer_and_super_admins_get_in(?Role $role, int $status): void
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role->value);
        }

        $this->actingAs($user)->get('/admin/supporters')->assertStatus($status);
    }

    #[Test]
    public function when_the_old_sponsors_address_is_opened_then_it_goes_to_supporters(): void
    {
        $this->actingAs($this->treasurer)->get('/admin/sponsors')->assertRedirect('/admin/supporters');
    }

    #[Test]
    public function when_the_old_lists_are_imported_then_their_totals_are_kept_and_it_runs_once(): void
    {
        $this->artisan('supporters:import-lists')
            ->expectsOutputToContain('sponsors: 10 contributions for 10 supporters across 3 events')
            ->expectsOutputToContain('donors: 9 contributions for 9 supporters');
        $this->artisan('supporters:import-lists')->expectsOutputToContain('already imported');

        $this->assertSame(138000000, Contribution::query()->where('type', 'sponsorship')->sum('amount_cents'));
        $this->assertSame(100000000, Contribution::query()->where('type', 'donation')->sum('amount_cents'));
        $this->assertSame(1, Supporter::query()->where('public_note', 'A/L 1996')->count());
    }
}
