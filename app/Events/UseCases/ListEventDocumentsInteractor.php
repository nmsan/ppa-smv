<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\DocumentKind;
use App\Events\Entities\Models\EventDocument;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;

/** The Documents tab: the event's files, newest first. */
final readonly class ListEventDocumentsInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);
        $seesAll = $this->access->seesAllEvents($user);

        return [
            ...$this->header->for($user, $event),
            'documents' => $event->documents()->with('uploader:id,name')->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(fn (EventDocument $d) => [
                    'id' => $d->id,
                    'title' => $d->title,
                    'kind' => $d->kind->value,
                    'kind_label' => $d->kind->label(),
                    'file_name' => $d->original_name,
                    'mime_type' => $d->mime_type,
                    'size_bytes' => $d->size_bytes,
                    'uploaded_by' => $d->uploader?->name,
                    'uploaded_at' => $d->created_at->format('Y-m-d H:i'),
                    'can_delete' => $seesAll || $d->uploaded_by === $user->id,
                ])->values()->all(),
            'kinds' => DocumentKind::options(),
        ];
    }
}
