<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Contracts;

use App\Foundation\UseCases\Payments\PaymentRedirect;
use App\Foundation\UseCases\Payments\PaymentRequest;
use App\Foundation\UseCases\Payments\PaymentResult;

/**
 * Takes payments online. The gateway is not chosen yet (ComBank's IPG or
 * PayHere, see docs/research); each will be one adapter behind this contract.
 */
interface PaymentGateway
{
    /** False when online payment is switched off. */
    public function enabled(): bool;

    /** Opens a payment; send the payer to the returned address. */
    public function checkout(PaymentRequest $request): PaymentRedirect;

    /**
     * Reads what the gateway sent to the return or notify address and checks it
     * really came from the gateway. Refuses anything it cannot verify.
     *
     * @param  array<string, mixed>  $data
     */
    public function confirm(array $data): PaymentResult;
}
