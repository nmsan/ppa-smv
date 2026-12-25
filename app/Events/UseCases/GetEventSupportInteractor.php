<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Events\Entities\Models\Event;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\PledgeBenefit;
use App\Fundraising\Entities\Models\SponsorshipPackage;
use App\Fundraising\Entities\Models\SponsorshipPledge;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Sponsors & donations tab: pledged, received and owed; each sponsor
 * with their package, payments and benefits; the donations; the packages.
 * Anonymous donors are named only to those who can see the money anyway
 * (everyone on this page manages the event), with the flag shown.
 */
final readonly class GetEventSupportInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header, private GetBooksChoicesInteractor $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId, ?string $supporterSearch = null): array
    {
        $event = $this->managedEvent($user, $eventId);
        $fundraisingId = $event->fundraising_event_id;

        /** @var Collection<int, Contribution> $lines */
        $lines = $fundraisingId === null ? collect() : Contribution::query()->where('event_id', $fundraisingId)
            ->with('supporter')->orderByDesc('received_on')->orderByDesc('created_at')->get();
        /** @var Collection<int, SponsorshipPledge> $pledges */
        $pledges = $fundraisingId === null ? collect() : SponsorshipPledge::query()->where('fundraising_event_id', $fundraisingId)
            ->with(['supporter', 'package', 'benefits'])->orderBy('agreed_on')->get();

        $sponsorships = $lines->where('type', ContributionType::Sponsorship);
        $counting = fn (Collection $c) => $c->whereNull('voided_at');
        $livePledges = $pledges->whereNull('voided_at');

        $pledged = (int) $livePledges->sum('amount_cents');
        $receivedSponsorship = (int) $counting($sponsorships)->sum('amount_cents');
        $owed = (int) $livePledges->sum(fn (SponsorshipPledge $p) => max(0, $p->amount_cents - (int) $counting($sponsorships->where('pledge_id', $p->id))->sum('amount_cents')));

        return [
            ...$this->header->for($user, $event),
            // The account (and fund) pickers once the books are open; null until then.
            'books' => $this->books->execute($user),
            'linked' => $fundraisingId === null ? null : ['id' => $fundraisingId, 'name' => FundraisingEvent::query()->find($fundraisingId)?->name],
            'summary' => [
                'pledged_cents' => $pledged,
                'sponsorship_cents' => $receivedSponsorship,
                'owed_cents' => $owed,
                'donation_cents' => (int) $counting($lines->where('type', ContributionType::Donation))->sum('amount_cents'),
                'donors' => $counting($lines->where('type', ContributionType::Donation))->count(),
            ],
            'sponsors' => $this->sponsors($pledges, $sponsorships),
            'donations' => $lines->where('type', ContributionType::Donation)->values()->map(fn (Contribution $c) => $this->line($c))->all(),
            'packages' => $fundraisingId === null ? [] : SponsorshipPackage::query()->where('fundraising_event_id', $fundraisingId)
                ->orderByDesc('amount_cents')->get()
                ->map(fn (SponsorshipPackage $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'amount_cents' => $p->amount_cents,
                    'benefits' => $p->benefits,
                    'pledges' => $livePledges->where('package_id', $p->id)->count(),
                ])->values()->all(),
            'unlinked_fundraising_events' => $fundraisingId !== null || ! $this->access->canCreateEvents($user) ? [] : FundraisingEvent::query()
                ->whereNotIn('id', Event::query()->whereNotNull('fundraising_event_id')->select('fundraising_event_id'))
                ->orderByDesc('held_on')->orderBy('name')->get(['id', 'name'])
                ->map(fn (FundraisingEvent $f) => ['id' => $f->id, 'name' => $f->name])->values()->all(),
            'supporter_search' => $supporterSearch ?? '',
            'supporters' => $this->supporters($supporterSearch),
            'can_void' => $this->access->canVoidSupport($user),
        ];
    }

    /**
     * One row per sponsor: each pledge, plus anyone who gave a sponsorship
     * without a pledge, with what they paid and the benefits promised.
     *
     * @param  Collection<int, SponsorshipPledge>  $pledges
     * @param  Collection<int, Contribution>  $sponsorships
     * @return list<array<string, mixed>>
     */
    private function sponsors(Collection $pledges, Collection $sponsorships): array
    {
        $rows = $pledges->map(function (SponsorshipPledge $p) use ($sponsorships): array {
            $payments = $sponsorships->where('pledge_id', $p->id);
            $received = (int) $payments->whereNull('voided_at')->sum('amount_cents');

            return [
                'key' => 'pledge-'.$p->id,
                'pledge_id' => $p->id,
                'supporter' => $this->supporter($p->supporter),
                'package' => $p->package?->name,
                'pledged_cents' => $p->amount_cents,
                'received_cents' => $received,
                'owed_cents' => $p->isVoided() ? 0 : max(0, $p->amount_cents - $received),
                'agreed_on' => $p->agreed_on->toDateString(),
                'notes' => $p->notes,
                'voided' => $p->isVoided(),
                'void_reason' => $p->void_reason,
                'benefits' => $p->benefits->map(fn (PledgeBenefit $b) => [
                    'id' => $b->id,
                    'description' => $b->description,
                    'delivered' => $b->delivered_at !== null,
                ])->values()->all(),
                'payments' => $payments->values()->map(fn (Contribution $c) => $this->line($c))->all(),
            ];
        });

        $without = $sponsorships->whereNull('pledge_id')->groupBy('supporter_id')->map(fn (Collection $payments) => [
            'key' => 'supporter-'.$payments->first()->supporter_id,
            'pledge_id' => null,
            'supporter' => $this->supporter($payments->first()->supporter),
            'package' => null,
            'pledged_cents' => 0,
            'received_cents' => (int) $payments->whereNull('voided_at')->sum('amount_cents'),
            'owed_cents' => 0,
            'agreed_on' => null,
            'notes' => null,
            'voided' => false,
            'void_reason' => null,
            'benefits' => [],
            'payments' => $payments->values()->map(fn (Contribution $c) => $this->line($c))->all(),
        ]);

        return $rows->concat($without->values())->values()->all();
    }

    /** @return array<string, mixed> */
    private function line(Contribution $c): array
    {
        return [
            'id' => $c->id,
            'supporter' => $this->supporter($c->supporter),
            'amount_cents' => $c->amount_cents,
            'received_on' => $c->received_on?->toDateString(),
            'reference' => $c->reference,
            'anonymous' => $c->anonymous,
            'pledge_id' => $c->pledge_id,
            'voided' => $c->isVoided(),
            'void_reason' => $c->void_reason,
        ];
    }

    /** @return array{id: string, name: string, email: ?string, phone: ?string} */
    private function supporter(Supporter $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'email' => $s->email, 'phone' => $s->phone];
    }

    /** @return list<array<string, mixed>> */
    private function supporters(?string $search): array
    {
        $search = trim((string) $search);
        if (mb_strlen($search) < 2) {
            return [];
        }
        $like = '%'.addcslashes($search, '%_\\').'%';

        return Supporter::query()
            ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('contact_name', 'like', $like)->orWhere('email', 'like', $like))
            ->orderBy('name')->limit(8)->get()
            ->map(fn (Supporter $s) => ['id' => $s->id, 'name' => $s->name, 'kind' => $s->kind->value, 'email' => $s->email])
            ->values()->all();
    }
}
