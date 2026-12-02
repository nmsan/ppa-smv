<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\UpdateProfileRequest;

final readonly class UpdateProfileInteractor
{
    public function execute(User $user, UpdateProfileRequest $request): User
    {
        if (User::query()->where('email', $request->email)->whereKeyNot($user->id)->exists()) {
            throw IAMException::emailTaken();
        }

        $user->fill(['name' => $request->name, 'email' => $request->email]);

        // A new address must be verified again.
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user;
    }
}
