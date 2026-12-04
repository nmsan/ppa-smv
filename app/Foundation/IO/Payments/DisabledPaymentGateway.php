<?php

declare(strict_types=1);

namespace App\Foundation\IO\Payments;

use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Exceptions\PaymentException;
use App\Foundation\UseCases\Payments\PaymentRedirect;
use App\Foundation\UseCases\Payments\PaymentRequest;
use App\Foundation\UseCases\Payments\PaymentResult;

/** No online payment: no gateway chosen, or the fake one asked for outside development. */
final class DisabledPaymentGateway implements PaymentGateway
{
    public function enabled(): bool
    {
        return false;
    }

    public function checkout(PaymentRequest $request): PaymentRedirect
    {
        throw PaymentException::unavailable();
    }

    public function confirm(array $data): PaymentResult
    {
        throw PaymentException::unverified();
    }
}
