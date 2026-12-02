<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\ResetForgottenPasswordRequest;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final readonly class ResetForgottenPasswordInteractor
{
    /** @return string the status message to show on the sign-in page */
    public function execute(ResetForgottenPasswordRequest $request): string
    {
        $status = Password::reset(
            ['email' => $request->email, 'password' => $request->password, 'token' => $request->token],
            function (User $user) use ($request): void {
                // A new remember token signs out "remember me" sessions on other devices.
                $user->forceFill(['password' => $request->password, 'remember_token' => Str::random(60)])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PasswordReset) {
            throw IAMException::resetFailed($status);
        }

        return __($status);
    }
}
