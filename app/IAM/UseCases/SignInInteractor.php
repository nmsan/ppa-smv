<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\SignInRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Checks the email and password; starting the session is left to the caller.
 * Five wrong tries from one address lock that email out for a minute.
 */
final readonly class SignInInteractor
{
    private const MAX_ATTEMPTS = 5;

    public function execute(SignInRequest $request): User
    {
        $key = Str::transliterate(Str::lower($request->email).'|'.$request->ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw IAMException::tooManySignInAttempts(RateLimiter::availableIn($key));
        }

        $credentials = ['email' => $request->email, 'password' => $request->password];
        $provider = Auth::guard('web')->getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($key);

            throw IAMException::wrongCredentials();
        }

        RateLimiter::clear($key);
        $provider->rehashPasswordIfRequired($user, $credentials);

        return $user;
    }
}
