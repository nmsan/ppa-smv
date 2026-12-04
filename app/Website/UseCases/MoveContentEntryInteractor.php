<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;
use App\Website\UseCases\Requests\MoveContentEntryRequest;
use Illuminate\Support\Facades\DB;

/** Moves an entry one place up or down in its list. At either end it stays put. */
final readonly class MoveContentEntryInteractor
{
    use EditsContent;

    public function execute(User $user, string $type, string $entryId, MoveContentEntryRequest $request): void
    {
        $this->authorise($user);
        $this->collection($type);
        $entry = $this->entryOf($type, $entryId);
        $up = $request->direction === 'up';

        $neighbour = ContentEntry::query()->where('type', $type)
            ->where('position', $up ? '<' : '>', $entry->position)
            ->orderBy('position', $up ? 'desc' : 'asc')
            ->first();

        if ($neighbour) {
            DB::transaction(function () use ($entry, $neighbour): void {
                [$entry->position, $neighbour->position] = [$neighbour->position, $entry->position];
                $entry->save();
                $neighbour->save();
            });
            SiteContent::flush();
        }
    }
}
