<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\Foundation\UseCases\Contracts\ImageStore;
use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Requests\ChangeProfilePhotoRequest;

final readonly class ChangeProfilePhotoInteractor
{
    public function __construct(private ImageStore $images) {}

    public function execute(User $user, ChangeProfilePhotoRequest $request): User
    {
        $old = $user->avatar_path;

        $user->avatar_path = $this->images->store($request->avatar, 'avatars');
        $user->save();

        // Removed only once the new one is saved, so a failed upload keeps the old photo.
        if ($old) {
            $this->images->delete($old);
        }

        return $user;
    }
}
