<?php

declare(strict_types=1);

namespace App\Foundation\IO\Http\Controllers;

use App\Foundation\IO\Payments\FakePaymentGateway;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Exceptions\PaymentException;
use App\Foundation\UseCases\Payments\PaymentOutcome;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The fake gateway's payment page, for testing without moving money. Its
 * routes exist only in the local and testing environments (routes/public.php),
 * and it answers only while the fake gateway is the one in use.
 */
class FakeGatewayController extends Controller
{
    public function show(string $reference, PaymentGateway $gateway): Response
    {
        $payment = $this->fake($gateway)->payment($reference) ?? throw PaymentException::unknownPayment();

        return Inertia::render('fake-gateway', [
            'payment' => [
                'reference' => $payment['reference'],
                'amount_cents' => $payment['amount_cents'],
                'description' => $payment['description'],
                'payer_name' => $payment['payer_name'],
            ],
        ]);
    }

    public function complete(Request $request, string $reference, PaymentGateway $gateway): HttpResponse
    {
        $request->validate(['outcome' => ['required', Rule::enum(PaymentOutcome::class)]]);
        $fake = $this->fake($gateway);
        $payment = $fake->payment($reference) ?? throw PaymentException::unknownPayment();
        $data = $fake->complete($reference, PaymentOutcome::from($request->string('outcome')->toString()));

        // A full page visit back to the site, as a real gateway's redirect would be.
        return Inertia::location($fake->returnUrlFor($payment['return_url'], $data));
    }

    private function fake(PaymentGateway $gateway): FakePaymentGateway
    {
        return $gateway instanceof FakePaymentGateway ? $gateway : throw PaymentException::unknownPayment();
    }
}
