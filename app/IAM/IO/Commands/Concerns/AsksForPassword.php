<?php

declare(strict_types=1);

namespace App\IAM\IO\Commands\Concerns;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Asks for a new password twice, hidden as it is typed. The password is never a
 * command-line argument, so it does not end up in shell history.
 */
trait AsksForPassword
{
    private function askForPassword(string $whenGivingUp = 'Password not changed.'): ?string
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $password = (string) $this->secret('New password (at least 8 characters)');
            $confirmation = (string) $this->secret('Type it again');

            $validator = Validator::make(
                ['password' => $password, 'password_confirmation' => $confirmation],
                ['password' => ['required', 'confirmed', Password::min(8)]],
            );

            if ($validator->passes()) {
                return $password;
            }

            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
        }

        $this->error($whenGivingUp);

        return null;
    }
}
