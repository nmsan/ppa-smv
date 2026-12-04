<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\ConfirmPasswordRequest;
use Illuminate\Support\Facades\Hash;

/** Before a sensitive page: the person signed in proves they are still at the keyboard. */
final readonly class ConfirmPasswordInteractor
{
    public function execute(User $user, ConfirmPasswordRequest $request): void
    {
        if (! Hash::check($request->password, $user->password)) {
            throw IAMException::passwordWrong();
        }
    }
}
