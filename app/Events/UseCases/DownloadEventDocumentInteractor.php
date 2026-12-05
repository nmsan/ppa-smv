<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventPlans;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\DocumentStore;
use App\Events\UseCases\Responses\TicketFile;
use App\IAM\Entities\Models\User;

final readonly class DownloadEventDocumentInteractor
{
    use FindsEventPlans, FindsManagedEvent;

    public function __construct(private EventAccess $access, private DocumentStore $store) {}

    public function execute(User $user, string $eventId, string $documentId): TicketFile
    {
        $document = $this->document($this->managedEvent($user, $eventId), $documentId);

        return new TicketFile($document->downloadName(), $document->mime_type, $this->store->read($document->path));
    }
}
