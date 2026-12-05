<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Testing\FakeEventNotifier;
use App\Events\UseCases\AddSponsorshipPackageInteractor;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\DeleteSponsorshipPackageInteractor;
use App\Events\UseCases\EventStatement;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetEventSupportInteractor;
use App\Events\UseCases\LinkFundraisingEventInteractor;
use App\Events\UseCases\MarkBenefitDeliveredInteractor;
use App\Events\UseCases\RecordEventContributionInteractor;
use App\Events\UseCases\RecordSponsorshipPledgeInteractor;
use App\Events\UseCases\Requests\BenefitDeliveredRequest;
use App\Events\UseCases\Requests\EventContributionRequest;
use App\Events\UseCases\Requests\LinkFundraisingEventRequest;
use App\Events\UseCases\Requests\SponsorshipPackageRequest;
use App\Events\UseCases\Requests\SponsorshipPledgeRequest;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Events\UseCases\VoidEventContributionInteractor;
use App\Events\UseCases\VoidSponsorshipPledgeInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\SponsorshipPackage;
use App\Fundraising\Entities\Models\SponsorshipPledge;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\GetPublicBoardInteractor;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Sponsors and donations managed from the event, kept as Fundraising contributions. */
final class EventSupportTest extends TestCase
{
    private Event $event;

    private User $treasurer;

    private User $admin;

    private Supporter $hardware;

    private FakeEventNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->event->admins()->attach($this->admin->id);
        $this->hardware = Supporter::factory()->create(['name' => 'Madampe Hardware', 'email' => 'accounts@hardware.test']);

        $this->notifier = new FakeEventNotifier;
        $this->app->instance(EventNotifier::class, $this->notifier);
    }

    /** @param  array<string, mixed>  $fields */
    private function give(string $type, string $amount, array $fields = [], ?User $by = null): Contribution
    {
        return app(RecordEventContributionInteractor::class)->execute($by ?? $this->admin, $this->event->id, EventContributionRequest::validateAndCreate([
            'type' => $type,
            'amount' => $amount,
            'received_on' => '2027-01-09',
            'supporter_id' => $this->hardware->id,
            ...$fields,
        ]));
    }

    private function gold(): SponsorshipPackage
    {
        return app(AddSponsorshipPackageInteractor::class)->execute($this->admin, $this->event->id, SponsorshipPackageRequest::validateAndCreate([
            'name' => 'Gold',
            'amount' => '250,000',
            'benefits' => "Logo on the banner\nTable for 10",
        ]));
    }

    /** @param  array<string, mixed>  $fields */
    private function pledge(array $fields = []): SponsorshipPledge
    {
        return app(RecordSponsorshipPledgeInteractor::class)->execute($this->admin, $this->event->id, SponsorshipPledgeRequest::validateAndCreate([
            'supporter_id' => $this->hardware->id,
            'agreed_on' => '2027-01-05',
            ...$fields,
        ]));
    }

    #[Test]
    public function when_the_first_donation_is_recorded_then_the_event_gets_its_fundraising_event(): void
    {
        $line = $this->give('donation', '10,000');

        $this->event->refresh();
        $this->assertNotNull($this->event->fundraising_event_id);
        $this->assertSame('Dinner dance 2027', FundraisingEvent::query()->find($this->event->fundraising_event_id)->name);
        $this->assertSame($this->event->fundraising_event_id, $line->event_id);
        $this->assertSame(ContributionType::Donation, $line->type);
    }

    #[Test]
    public function when_a_fundraising_event_of_the_same_name_exists_then_it_is_taken_over(): void
    {
        $existing = FundraisingEvent::query()->create(['name' => 'Dinner Dance 2027']);

        $this->give('donation', '10,000');

        $this->assertSame($existing->id, $this->event->fresh()->fundraising_event_id);
    }

    #[Test]
    public function when_the_treasurer_links_an_existing_fundraising_event_then_its_contributions_show_on_the_event(): void
    {
        $existing = FundraisingEvent::query()->create(['name' => 'Annual dinner']);
        Contribution::record($this->hardware, ContributionType::Sponsorship, $existing, Money::fromRupees(50000), CarbonImmutable::today(), null, null, $this->treasurer)->save();

        app(LinkFundraisingEventInteractor::class)->execute($this->treasurer, $this->event->id, LinkFundraisingEventRequest::from(['fundraising_event_id' => $existing->id]));

        $page = app(GetEventSupportInteractor::class)->execute($this->treasurer, $this->event->id);
        $this->assertSame(5_000_000, $page['summary']['sponsorship_cents']);
    }

    #[Test]
    public function when_an_event_admin_links_a_fundraising_event_then_it_is_refused(): void
    {
        $existing = FundraisingEvent::query()->create(['name' => 'Annual dinner']);

        $this->expectExceptionObject(EventsException::onlyTreasurer());
        app(LinkFundraisingEventInteractor::class)->execute($this->admin, $this->event->id, LinkFundraisingEventRequest::from(['fundraising_event_id' => $existing->id]));
    }

    #[Test]
    public function when_a_sponsor_pledges_a_package_then_its_amount_and_benefits_are_copied(): void
    {
        $gold = $this->gold();

        $pledge = $this->pledge(['package_id' => $gold->id, 'benefits' => ['Mention on stage']]);

        $this->assertSame(25_000_000, $pledge->amount_cents);
        $this->assertSame(['Logo on the banner', 'Table for 10', 'Mention on stage'], $pledge->benefits()->pluck('description')->all());
    }

    #[Test]
    public function when_a_sponsor_pays_part_of_their_pledge_then_the_rest_is_owed(): void
    {
        $pledge = $this->pledge(['package_id' => $this->gold()->id]);

        $this->give('sponsorship', '100,000', ['pledge_id' => $pledge->id]);

        $page = app(GetEventSupportInteractor::class)->execute($this->treasurer, $this->event->id);
        $this->assertSame(25_000_000, $page['summary']['pledged_cents']);
        $this->assertSame(10_000_000, $page['summary']['sponsorship_cents']);
        $this->assertSame(15_000_000, $page['summary']['owed_cents']);
        $this->assertSame(15_000_000, $page['sponsors'][0]['owed_cents']);
        $this->assertSame('Gold', $page['sponsors'][0]['package']);
    }

    #[Test]
    public function when_a_payment_points_at_another_sponsors_pledge_then_it_is_refused(): void
    {
        $pledge = $this->pledge(['amount' => '50,000']);
        $other = Supporter::factory()->create();

        $this->expectExceptionObject(FundraisingException::pledgeOfAnother());
        $this->give('sponsorship', '50,000', ['pledge_id' => $pledge->id, 'supporter_id' => $other->id]);
    }

    #[Test]
    public function when_support_comes_in_then_the_statement_counts_it_as_income_and_owed_pledges_as_outstanding(): void
    {
        $pledge = $this->pledge(['amount' => '200,000']);
        $this->give('sponsorship', '150,000', ['pledge_id' => $pledge->id]);
        $this->give('donation', '20,000');

        $s = app(EventStatement::class)->for($this->event->fresh());

        $this->assertSame(17_000_000, $s['income']['actual_cents']);
        $this->assertSame(['sponsorships', 'donations'], array_column($s['income']['rows'], 'category'));
        $this->assertSame(5_000_000, $s['outstanding']['pledges_cents']);
    }

    #[Test]
    public function when_support_is_recorded_then_the_supporter_is_thanked_unless_turned_off(): void
    {
        $this->give('sponsorship', '50,000');
        $this->give('sponsorship', '10,000', ['send_thanks' => false]);

        $this->assertSame(['accounts@hardware.test'], $this->notifier->recipients());
        $this->assertSame('Thank you for supporting Dinner dance 2027', $this->notifier->sent[0]->subject);
    }

    #[Test]
    public function when_a_new_supporter_is_typed_in_then_their_account_is_opened(): void
    {
        $line = $this->give('donation', '5,000', ['supporter_id' => null, 'new_supporter_name' => 'Kamala Perera', 'new_supporter_kind' => 'individual']);

        $this->assertSame('Kamala Perera', $line->supporter->name);
    }

    #[Test]
    public function when_a_typed_supporter_already_exists_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::supporterExists('Madampe Hardware'));
        $this->give('donation', '5,000', ['supporter_id' => null, 'new_supporter_name' => 'madampe hardware']);
    }

    #[Test]
    public function when_a_donation_is_anonymous_then_it_is_kept_off_the_public_board_but_counts(): void
    {
        $this->give('donation', '5,000', ['anonymous' => true]);

        $this->assertSame([], app(GetPublicBoardInteractor::class)->execute(ContributionType::Donation));
        $this->assertSame(500_000, app(GetEventSupportInteractor::class)->execute($this->treasurer, $this->event->id)['summary']['donation_cents']);
    }

    #[Test]
    public function when_an_event_admin_voids_a_donation_then_it_is_refused(): void
    {
        $line = $this->give('donation', '5,000');

        $this->expectExceptionObject(EventsException::onlyTreasurerVoidsSupport());
        app(VoidEventContributionInteractor::class)->execute($this->admin, $this->event->id, $line->id, VoidExpenseRequest::from(['reason' => 'Wrong']));
    }

    #[Test]
    public function when_the_treasurer_voids_a_pledge_then_it_is_no_longer_owed(): void
    {
        $pledge = $this->pledge(['amount' => '100,000']);

        app(VoidSponsorshipPledgeInteractor::class)->execute($this->treasurer, $this->event->id, $pledge->id, VoidExpenseRequest::from(['reason' => 'Withdrew']));

        $this->assertSame(0, app(GetEventSupportInteractor::class)->execute($this->treasurer, $this->event->id)['summary']['owed_cents']);
    }

    #[Test]
    public function when_a_benefit_is_given_then_it_is_ticked(): void
    {
        $pledge = $this->pledge(['package_id' => $this->gold()->id]);
        $banner = $pledge->benefits()->first();

        app(MarkBenefitDeliveredInteractor::class)->execute($this->admin, $this->event->id, $banner->id, BenefitDeliveredRequest::from(['delivered' => true]));

        $this->assertTrue(app(GetEventSupportInteractor::class)->execute($this->treasurer, $this->event->id)['sponsors'][0]['benefits'][0]['delivered']);
    }

    #[Test]
    public function when_a_package_has_pledges_then_it_cannot_be_removed(): void
    {
        $gold = $this->gold();
        $this->pledge(['package_id' => $gold->id]);

        $this->expectExceptionObject(FundraisingException::packageInUse());
        app(DeleteSponsorshipPackageInteractor::class)->execute($this->admin, $this->event->id, $gold->id);
    }

    #[Test]
    public function when_a_pledge_is_saved_then_it_cannot_be_edited(): void
    {
        $pledge = $this->pledge(['amount' => '100,000']);
        $pledge->amount_cents = 1;

        $this->expectExceptionObject(FundraisingException::pledgeIsFixed());
        $pledge->save();
    }
}
