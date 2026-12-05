<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Exceptions\EventsException;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\SponsorshipPackage;
use App\Fundraising\Entities\Models\SponsorshipPledge;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\Entities\SupporterKind;

/** The event's fundraising records, and the supporter named on a form. */
trait FindsEventSupport
{
    /**
     * The event's fundraising event, linking or creating one on first use:
     * an unlinked fundraising event of the same name is taken over (it was
     * probably made for this event in Fundraising before the link existed),
     * otherwise a new one named after the event.
     */
    private function fundraisingFor(Event $event): FundraisingEvent
    {
        if ($event->fundraising_event_id !== null) {
            return FundraisingEvent::query()->findOrFail($event->fundraising_event_id);
        }

        $same = FundraisingEvent::query()->named($event->name)->first();
        $taken = $same !== null && Event::query()->where('fundraising_event_id', $same->id)->exists();
        $fundraising = $same !== null && ! $taken ? $same : FundraisingEvent::query()->create([
            'name' => $taken ? $event->name.' ('.$event->starts_at->format('j M Y').')' : $event->name,
            'held_on' => $event->starts_at->toDateString(),
        ]);

        $event->fundraising_event_id = $fundraising->id;
        $event->save();

        return $fundraising;
    }

    /** @param  object{supporterId: ?string, newSupporterName: ?string, newSupporterKind: ?SupporterKind, newSupporterEmail: ?string, newSupporterPhone: ?string}  $request */
    private function chosenSupporter(object $request): Supporter
    {
        if ($request->supporterId !== null) {
            return Supporter::query()->find($request->supporterId) ?? throw EventsException::supporterNotFound();
        }

        $name = trim((string) $request->newSupporterName);
        $existing = Supporter::query()->named($name)->first();
        if ($existing !== null) {
            throw EventsException::supporterExists($existing->name);
        }
        $supporter = Supporter::open($name, $request->newSupporterKind ?? SupporterKind::Business, [
            'email' => $request->newSupporterEmail,
            'phone' => $request->newSupporterPhone,
        ]);
        $supporter->save();

        return $supporter;
    }

    private function package(FundraisingEvent $fundraising, string $id): SponsorshipPackage
    {
        return SponsorshipPackage::query()->where('fundraising_event_id', $fundraising->id)->find($id)
            ?? throw EventsException::packageNotFound();
    }

    private function pledge(Event $event, string $id): SponsorshipPledge
    {
        return SponsorshipPledge::query()->where('fundraising_event_id', $event->fundraising_event_id ?? '')->find($id)
            ?? throw EventsException::pledgeNotFound();
    }
}
