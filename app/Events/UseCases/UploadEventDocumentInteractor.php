<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventDocument;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\DocumentStore;
use App\Events\UseCases\Requests\EventDocumentRequest;
use App\IAM\Entities\Models\User;

/**
 * Keeps a file with the event. Documents can still be added after the event
 * (the minutes, the photos, a final invoice).
 */
final readonly class UploadEventDocumentInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private DocumentStore $store) {}

    public function execute(User $user, string $eventId, EventDocumentRequest $request): EventDocument
    {
        $event = $this->managedEvent($user, $eventId);

        return EventDocument::query()->create([
            'event_id' => $event->id,
            'title' => $request->title(),
            'kind' => $request->kind,
            'path' => $this->store->store($request->file, 'event-documents/'.$event->id),
            'original_name' => $request->file->getClientOriginalName(),
            'mime_type' => $request->file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => (int) $request->file->getSize(),
            'uploaded_by' => $user->id,
        ]);
    }
}
