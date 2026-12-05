<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventPlans;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\DocumentStore;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;

/**
 * Removes a document added by mistake. Only whoever added it, or the
 * treasurer, so one admin cannot remove another's agreement.
 */
final readonly class DeleteEventDocumentInteractor
{
    use FindsEventPlans, FindsManagedEvent;

    public function __construct(private EventAccess $access, private DocumentStore $store) {}

    public function execute(User $user, string $eventId, string $documentId): string
    {
        $document = $this->document($this->managedEvent($user, $eventId), $documentId);
        if ($document->uploaded_by !== $user->id && ! $this->access->seesAllEvents($user)) {
            throw EventsException::notYourDocument();
        }

        $document->delete();
        $this->store->delete($document->path);

        return $document->title;
    }
}
