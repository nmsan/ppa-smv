<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Exceptions;

use App\Foundation\UseCases\Exceptions\ClientAwareException;

final class IAMException extends ClientAwareException
{
    public static function wrongCredentials(): self
    {
        return self::onField('email', __('auth.failed'));
    }

    public static function tooManySignInAttempts(int $seconds): self
    {
        return self::onField('email', __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]));
    }

    public static function currentPasswordWrong(): self
    {
        return self::onField('current_password', __('validation.current_password'));
    }

    public static function passwordWrong(): self
    {
        return self::onField('password', __('validation.current_password'));
    }

    public static function emailTaken(): self
    {
        return self::onField('email', __('validation.unique', ['attribute' => 'email']));
    }

    public static function resetFailed(string $status): self
    {
        return self::onField('email', __($status));
    }

    public static function accountExists(string $email): self
    {
        return self::onField('email', "An account with {$email} already exists.");
    }

    public static function noAccount(string $email): self
    {
        return self::onField('email', "No account with the email {$email}.");
    }

    public static function onlySuperAdmin(): self
    {
        return self::forbidden('Only a super admin can give people roles.');
    }

    public static function roleNotFound(): self
    {
        return self::notFound('No such role.');
    }

    public static function roleAppointedElsewhere(string $reason): self
    {
        return new self($reason);
    }

    public static function accountNotFound(): self
    {
        return self::onField('user_id', 'No account found. The person must sign up on the website first.');
    }
}
