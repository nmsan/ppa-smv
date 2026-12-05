<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\SponsorshipPledgeRequest;
use App\Foundation\Entities\Money;
use App\Fundraising\Entities\Models\PledgeBenefit;
use App\Fundraising\Entities\Models\SponsorshipPledge;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records what a sponsor has agreed to give: a package, or an amount agreed
 * with them. The package's benefits, and any extra ones, are copied onto the
 * pledge as a checklist, so later changes to the package leave it alone.
 */
final readonly class RecordSponsorshipPledgeInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, SponsorshipPledgeRequest $request): SponsorshipPledge
    {
        return DB::transaction(function () use ($user, $eventId, $request): SponsorshipPledge {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $fundraising = $this->fundraisingFor($event);
            $package = $request->packageId === null ? null : $this->package($fundraising, $request->packageId);
            $supporter = $this->chosenSupporter($request);

            $pledge = SponsorshipPledge::agree($fundraising, $supporter, $package,
                $request->amount() ?? Money::fromCents($package?->amount_cents ?? 0),
                $request->agreedOn(), $request->notes, $user);
            $pledge->save();

            $benefits = array_unique(array_filter(array_map('trim', [...($package?->benefits ?? []), ...$request->benefits]), fn ($b) => $b !== ''));
            foreach ($benefits as $benefit) {
                PledgeBenefit::query()->create(['pledge_id' => $pledge->id, 'description' => $benefit]);
            }

            return $pledge;
        });
    }
}
