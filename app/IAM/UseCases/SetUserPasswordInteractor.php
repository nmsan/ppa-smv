<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\SetUserPasswordRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** An administrator sets someone's password (they forgot it and have no access to their email). */
final readonly class SetUserPasswordInteractor
{
    public function execute(SetUserPasswordRequest $request): User
    {
        $user = User::query()->where('email', $request->email)->first()
            ?? throw IAMException::noAccount($request->email);

        DB::transaction(function () use ($user, $request): void {
            $user->forceFill(['password' => $request->password, 'remember_token' => Str::random(60)])->save();

            // Whoever was signed in with the old password is signed out.
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            activity('security')
                ->performedOn($user)
                ->event('password-reset')
                ->log('Password reset from the command line');
        });

        return $user;
    }
}
