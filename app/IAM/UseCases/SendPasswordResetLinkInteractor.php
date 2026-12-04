<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\UseCases\Requests\SendPasswordResetLinkRequest;
use Illuminate\Support\Facades\Password;

/** Answers the same whether or not the account exists, so the form cannot be used to find accounts. */
final readonly class SendPasswordResetLinkInteractor
{
    public function execute(SendPasswordResetLinkRequest $request): void
    {
        Password::sendResetLink(['email' => $request->email]);
    }
}
