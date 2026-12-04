<?php

declare(strict_types=1);

namespace App\Foundation\IO\Payments;

use App\Foundation\Entities\Money;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Exceptions\PaymentException;
use App\Foundation\UseCases\Payments\PaymentOutcome;
use App\Foundation\UseCases\Payments\PaymentRedirect;
use App\Foundation\UseCases\Payments\PaymentRequest;
use App\Foundation\UseCases\Payments\PaymentResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A pretend gateway for development and tests: its payment page (/fake-gateway)
 * lets the tester pay, decline or cancel, and no money moves. It signs its
 * results the way a real gateway does, so the confirming code is the same.
 * Never bound outside the local and testing environments (AppServiceProvider).
 */
final class FakePaymentGateway implements PaymentGateway
{
    private const KEEP_FOR_SECONDS = 7200;

    public function enabled(): bool
    {
        return true;
    }

    public function checkout(PaymentRequest $request): PaymentRedirect
    {
        $reference = 'FAKE-'.Str::upper(Str::random(12));
        Cache::put($this->key($reference), [
            'reference' => $reference,
            'order' => $request->orderId,
            'amount_cents' => $request->amount->cents,
            'description' => $request->description,
            'payer_name' => $request->payerName,
            'return_url' => $request->returnUrl,
        ], self::KEEP_FOR_SECONDS);

        return new PaymentRedirect(url('/fake-gateway/'.$reference), $reference);
    }

    /** The open payment, for the fake payment page; null once unknown or expired. @return ?array<string, mixed> */
    public function payment(string $reference): ?array
    {
        return Cache::get($this->key($reference));
    }

    /**
     * What the gateway sends back once the tester has chosen, signed.
     *
     * @return array<string, string>
     */
    public function complete(string $reference, PaymentOutcome $outcome): array
    {
        $payment = $this->payment($reference) ?? throw PaymentException::unknownPayment();
        Cache::forget($this->key($reference));

        $data = [
            'reference' => $reference,
            'order' => (string) $payment['order'],
            'outcome' => $outcome->value,
            'amount' => (string) ($outcome === PaymentOutcome::Paid ? $payment['amount_cents'] : 0),
        ];
        $data['signature'] = $this->sign($data);

        return $data;
    }

    public function confirm(array $data): PaymentResult
    {
        foreach (['reference', 'order', 'outcome', 'amount', 'signature'] as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field])) {
                throw PaymentException::unverified();
            }
        }
        if (! hash_equals($this->sign($data), $data['signature'])) {
            throw PaymentException::unverified();
        }
        $outcome = PaymentOutcome::tryFrom($data['outcome']) ?? throw PaymentException::unverified();

        return new PaymentResult($data['order'], $data['reference'], $outcome, Money::fromCents((int) $data['amount']));
    }

    /** @param  array<string, mixed>  $data */
    public function sign(array $data): string
    {
        $message = implode('|', [$data['reference'] ?? '', $data['order'] ?? '', $data['outcome'] ?? '', $data['amount'] ?? '']);

        return hash_hmac('sha256', $message, 'fake-gateway|'.config('app.key'));
    }

    /** The return address with the signed result, where the tester is sent after choosing. */
    public function returnUrlFor(string $returnUrl, array $data): string
    {
        return $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').http_build_query($data);
    }

    private function key(string $reference): string
    {
        return 'fake-gateway:'.$reference;
    }
}
