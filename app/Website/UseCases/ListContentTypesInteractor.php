<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\ContentTypes;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;

/** Every kind of website content, with how much there is and who changed it last. */
final readonly class ListContentTypesInteractor
{
    use EditsContent;

    /** @return list<array<string, mixed>> */
    public function execute(User $user): array
    {
        $this->authorise($user);

        $latest = ContentEntry::query()->with('editor:id,name')->orderByDesc('updated_at')->get()
            ->groupBy('type')->map(fn ($entries) => $entries->first());
        $counts = ContentEntry::query()->groupBy('type')->selectRaw('type, count(*) as total')->pluck('total', 'type');

        return collect(ContentTypes::all())->map(fn (array $t, string $key) => [
            'key' => $key,
            'label' => $t['label'],
            'description' => $t['description'] ?? null,
            'kind' => $t['kind'],
            'url' => $t['url'],
            'count' => $t['kind'] === 'collection' ? (int) ($counts[$key] ?? 0) : null,
            'updated' => $this->stamp($latest->get($key)),
        ])->values()->all();
    }
}
