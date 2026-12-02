<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\Foundation\UseCases\Contracts\ImageStore;
use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\ConfirmPasswordRequest;
use Illuminate\Support\Facades\Hash;

/** Closes the login. A membership record it was linked to stays, unlinked. */
final readonly class DeleteAccountInteractor
{
    public function __construct(private ImageStore $images) {}

    public function execute(User $user, ConfirmPasswordRequest $request): void
    {
        if (! Hash::check($request->password, $user->password)) {
            throw IAMException::passwordWrong();
        }

        $user->delete();

        if ($user->avatar_path) {
            $this->images->delete($user->avatar_path);
        }
    }
}
