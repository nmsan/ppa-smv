<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\Foundation\UseCases\Contracts\ImageStore;
use App\IAM\Entities\Models\User;
use App\Website\UseCases\Concerns\EditsContent;
use App\Website\UseCases\Requests\UploadContentImageRequest;
use Carbon\CarbonImmutable;

/** Stores a photo for website content, by month. Returns the address the content then uses. */
final readonly class UploadContentImageInteractor
{
    use EditsContent;

    public function __construct(private ImageStore $images) {}

    public function execute(User $user, UploadContentImageRequest $request): string
    {
        $this->authorise($user);

        return '/storage/'.$this->images->store($request->image, 'content/'.CarbonImmutable::now()->format('Y/m'));
    }
}
