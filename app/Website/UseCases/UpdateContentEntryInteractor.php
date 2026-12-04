<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;
use App\Website\UseCases\Requests\SaveContentRequest;

final readonly class UpdateContentEntryInteractor
{
    use EditsContent;

    public function execute(User $user, string $type, string $entryId, SaveContentRequest $request): ContentEntry
    {
        $this->authorise($user);
        $definition = $this->collection($type);
        $entry = $this->entryOf($type, $entryId);

        $entry->update(['data' => $this->validContent($definition, $request->data), 'updated_by' => $user->id]);
        SiteContent::flush();

        return $entry;
    }
}
