<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\EventPdfRenderer;
use App\Events\UseCases\Responses\StatementDocument;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** The event statement as a PDF, for the treasurer's report to the committee. */
final readonly class ExportEventStatementPdfInteractor
{
    use FindsManagedEvent;

    public function __construct(
        private EventAccess $access,
        private EventStatement $statement,
        private EventPdfRenderer $renderer,
    ) {}

    /** @return array{filename: string, pdf: string} */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);
        $valid = Ticket::query()->where('event_id', $event->id)->valid();

        $document = new StatementDocument(
            event: $event->name,
            when: $event->starts_at->format('l j F Y, g:i a'),
            venue: $event->venue,
            status: $event->status->label(),
            statement: $this->statement->for($event),
            support: $this->statement->support($event),
            people: (clone $valid)->count(),
            admitted: (clone $valid)->whereNotNull('admitted_at')->count(),
            preparedBy: $user->name,
            preparedAt: CarbonImmutable::now()->format('j F Y, g:i a'),
        );

        return [
            'filename' => Str::slug($event->name).'-statement.pdf',
            'pdf' => $this->renderer->statement($document),
        ];
    }
}
