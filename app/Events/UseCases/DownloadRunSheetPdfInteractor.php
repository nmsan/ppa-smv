<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventScheduleItem;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\EventPdfRenderer;
use App\Events\UseCases\Responses\RunSheetDocument;
use App\Events\UseCases\Responses\TicketFile;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The run sheet to print and hand out on the day, with the committee's phone
 * numbers so helpers know whom to call. It is for the committee only.
 */
final readonly class DownloadRunSheetPdfInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private RunSheet $runSheet, private EventPdfRenderer $renderer) {}

    public function execute(User $user, string $eventId): TicketFile
    {
        $event = $this->managedEvent($user, $eventId);

        $document = new RunSheetDocument(
            event: $event->name,
            date: $event->starts_at->format('l j F Y'),
            venue: $event->venue,
            items: array_map(fn (EventScheduleItem $item) => [
                'starts_at' => $item->starts_at,
                'ends_at' => $item->ends_at,
                'title' => $item->title,
                'notes' => $item->notes,
                'lead' => $item->lead?->member->full_name,
                'phone' => $item->lead?->member->phone,
            ], $this->runSheet->items($event)),
            committee: EventCommitteeMember::query()->where('event_id', $event->id)->current()->with('member:id,full_name,phone')->get()
                ->sortBy(fn (EventCommitteeMember $c) => [! $c->is_coordinator, $c->member->full_name])
                ->map(fn (EventCommitteeMember $c) => [
                    'name' => $c->member->full_name,
                    'responsibility' => $c->is_coordinator ? trim('Coordinator '.($c->responsibility ?? '')) : $c->responsibility,
                    'phone' => $c->member->phone,
                ])->values()->all(),
            printedAt: CarbonImmutable::now()->format('j F Y, g:i a'),
        );

        return new TicketFile(Str::slug($event->name).'-run-sheet.pdf', 'application/pdf', $this->renderer->runSheet($document));
    }
}
