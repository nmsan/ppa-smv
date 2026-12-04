<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;
use App\Website\UseCases\Requests\SaveContentRequest;

/** Saves a page that exists once (Goals, Contact us...). The website shows it at once. */
final readonly class SaveSinglePageInteractor
{
    use EditsContent;

    public function execute(User $user, string $type, SaveContentRequest $request): ContentEntry
    {
        $this->authorise($user);
        $data = $this->validContent($this->single($type), $request->data);

        $entry = ContentEntry::query()->updateOrCreate(['type' => $type], ['data' => $data, 'updated_by' => $user->id]);
        SiteContent::flush();

        return $entry;
    }
}
