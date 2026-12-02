<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\ContentSchema;
use App\Website\Entities\ContentTypes;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;

/**
 * What the editor's form starts from: a single page's content, a collection
 * entry being changed, or a blank collection entry being added (no $entryId).
 */
final readonly class GetContentFormInteractor
{
    use EditsContent;

    /** @return array{type: array<string, mixed>, entry: ?array<string, mixed>, blank: array<string, mixed>} */
    public function execute(User $user, string $type, ?string $entryId = null): array
    {
        $this->authorise($user);
        $definition = ContentTypes::get($type);

        $entry = match (true) {
            $definition['kind'] === 'single' => ContentEntry::query()->with('editor:id,name')->where('type', $type)->first(),
            $entryId !== null => $this->entryOf($type, $entryId)->load('editor:id,name'),
            default => null,
        };

        return [
            'type' => $this->typeProps($type, $definition),
            'entry' => $entry ? ['id' => $entry->id, 'data' => $entry->data, 'updated' => $this->stamp($entry)] : null,
            'blank' => ContentSchema::blank($definition['fields']),
        ];
    }
}
