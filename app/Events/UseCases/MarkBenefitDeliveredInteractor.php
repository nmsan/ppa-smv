<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\BenefitDeliveredRequest;
use App\Fundraising\Entities\Models\PledgeBenefit;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** Ticks a sponsor's benefit as given (the banner went up, the table was set), or unticks it. */
final readonly class MarkBenefitDeliveredInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $benefitId, BenefitDeliveredRequest $request): PledgeBenefit
    {
        $event = $this->managedEvent($user, $eventId);
        $benefit = PledgeBenefit::query()->with('pledge')->find($benefitId);
        if ($benefit === null || $benefit->pledge->fundraising_event_id !== $event->fundraising_event_id) {
            throw EventsException::benefitNotFound();
        }

        $benefit->markDelivered($request->delivered, $user, CarbonImmutable::now());
        $benefit->save();

        return $benefit;
    }
}
