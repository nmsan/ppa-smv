<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;
use App\Website\UseCases\Requests\SaveContentRequest;

/** Adds a news post, project... at the top or the bottom of its list, as the type says. */
final readonly class AddContentEntryInteractor
{
    use EditsContent;

    public function execute(User $user, string $type, SaveContentRequest $request): ContentEntry
    {
        $this->authorise($user);
        $definition = $this->collection($type);
        $data = $this->validContent($definition, $request->data);

        $positions = ContentEntry::query()->where('type', $type);
        $position = $definition['new_first'] ? ($positions->min('position') ?? 0) - 1 : ($positions->max('position') ?? -1) + 1;

        $entry = ContentEntry::query()->create(['type' => $type, 'data' => $data, 'position' => $position, 'updated_by' => $user->id]);
        SiteContent::flush();

        return $entry;
    }
}
