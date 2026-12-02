<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\Foundation\UseCases\Contracts\ImageStore;
use App\IAM\Entities\Models\User;

final readonly class RemoveProfilePhotoInteractor
{
    public function __construct(private ImageStore $images) {}

    public function execute(User $user): User
    {
        if ($user->avatar_path) {
            $this->images->delete($user->avatar_path);
            $user->avatar_path = null;
            $user->save();
        }

        return $user;
    }
}
