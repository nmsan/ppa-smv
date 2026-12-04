<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Requests\RegisterAccountRequest;
use Illuminate\Auth\Events\Registered;

/** Anyone may open an account; it has no role until they join or are given one. */
final readonly class RegisterAccountInteractor
{
    public function execute(RegisterAccountRequest $request): User
    {
        $user = User::query()->create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
        ]);

        event(new Registered($user));

        return $user;
    }
}
