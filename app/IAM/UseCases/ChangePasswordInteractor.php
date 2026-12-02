<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\ChangePasswordRequest;
use Illuminate\Support\Facades\Hash;

final readonly class ChangePasswordInteractor
{
    public function execute(User $user, ChangePasswordRequest $request): void
    {
        if (! Hash::check($request->currentPassword, $user->password)) {
            throw IAMException::currentPasswordWrong();
        }

        $user->update(['password' => $request->password]);
    }
}
