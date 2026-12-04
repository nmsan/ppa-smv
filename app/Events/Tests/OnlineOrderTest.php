<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\OrderStatus;
use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\ConfirmTicketPaymentInteractor;
use App\Events\UseCases\Requests\StartTicketOrderRequest;
use App\Events\UseCases\StartTicketOrderInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Payments\DisabledPaymentGateway;
use App\Foundation\IO\Payments\FakePaymentGateway;
use App\Foundation\Testing\TestCase;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Exceptions\PaymentException;
use App\Foundation\UseCases\Payments\PaymentOutcome;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Online orders: places held while paying, tickets only for a verified payment, and only once. */
final class OnlineOrderTest extends TestCase
{
    private Event $event;

    private TicketType $couple;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), null, null, null, 2, User::factory()->create());
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->couple = TicketType::define($this->event, 'Couple', Money::fromRupees(15000), 2, null, false);
        $this->couple->save();
        $this->gateway = app(PaymentGateway::class);
    }

    /** @return array<string, string> what the fake gateway sends back */
    private function orderAndPay(PaymentOutcome $outcome = PaymentOutcome::Paid): array
    {
        $redirect = app(StartTicketOrderInteractor::class)->execute(null, $this->event->id, StartTicketOrderRequest::from([
            'buyer_name' => 'Ruwan Dias',
            'buyer_email' => 'ruwan@example.test',
            'lines' => [['ticket_type_id' => $this->couple->id, 'quantity' => 1]],
        ]));

        return $this->gateway->complete($redirect->reference, $outcome);
    }

    #[Test]
    public function when_testing_then_the_fake_gateway_is_used(): void
    {
        $this->assertInstanceOf(FakePaymentGateway::class, $this->gateway);
    }

    #[Test]
    public function when_the_app_runs_in_production_then_the_fake_gateway_is_never_used(): void
    {
        $this->app['env'] = 'production';
        $this->app->forgetInstance(PaymentGateway::class);

        $this->assertInstanceOf(DisabledPaymentGateway::class, app(PaymentGateway::class));
    }

    #[Test]
    public function when_a_paid_result_is_confirmed_then_the_order_is_paid_and_its_tickets_issued(): void
    {
        $order = app(ConfirmTicketPaymentInteractor::class)->execute($this->orderAndPay());

        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(PaymentMethod::Online, $order->sale->payment_method);
        $this->assertSame(2, $order->sale->tickets()->count());
    }

    #[Test]
    public function when_the_same_payment_is_confirmed_twice_then_the_tickets_are_issued_once(): void
    {
        $callback = $this->orderAndPay();

        app(ConfirmTicketPaymentInteractor::class)->execute($callback);
        app(ConfirmTicketPaymentInteractor::class)->execute($callback);

        $this->assertSame(1, TicketSale::query()->count());
    }

    #[Test]
    public function when_the_result_has_been_tampered_with_then_it_is_refused(): void
    {
        $callback = $this->orderAndPay(PaymentOutcome::Declined);
        $callback['outcome'] = 'paid';

        $this->expectExceptionObject(PaymentException::unverified());
        app(ConfirmTicketPaymentInteractor::class)->execute($callback);
    }

    #[Test]
    public function when_the_amount_paid_differs_from_the_order_then_it_is_refused(): void
    {
        $callback = $this->orderAndPay();
        $callback['amount'] = '100';
        $callback['signature'] = $this->gateway->sign($callback);

        $this->expectExceptionObject(PaymentException::amountMismatch());
        app(ConfirmTicketPaymentInteractor::class)->execute($callback);
    }

    #[Test]
    public function when_payment_arrives_after_the_hold_ran_out_and_the_places_are_gone_then_it_is_marked_for_refund(): void
    {
        $callback = $this->orderAndPay();
        CarbonImmutable::setTestNow('2027-01-10 10:30');
        $other = TicketSale::record($this->event, 'Amali', '0711234567', null, null, PaymentMethod::Cash, null, null, [[$this->couple, 1]], null);
        $other->save();
        $other->issueTickets();

        $order = app(ConfirmTicketPaymentInteractor::class)->execute($callback);

        $this->assertSame(OrderStatus::NeedsRefund, $order->status);
        $this->assertNull($order->sale_id);
    }

    #[Test]
    public function when_payment_arrives_after_the_hold_ran_out_but_places_remain_then_the_tickets_are_issued(): void
    {
        $callback = $this->orderAndPay();
        CarbonImmutable::setTestNow('2027-01-10 10:30');

        $this->assertSame(OrderStatus::Paid, app(ConfirmTicketPaymentInteractor::class)->execute($callback)->status);
    }

    #[Test]
    public function when_an_order_is_made_then_its_places_are_held_until_it_expires(): void
    {
        $this->orderAndPay(PaymentOutcome::Cancelled);
        $order = TicketOrder::query()->firstOrFail();

        $this->assertSame('2027-01-10 10:15', $order->expires_at->format('Y-m-d H:i'));
    }

    #[Test]
    public function when_a_payment_arrives_for_an_order_already_cancelled_then_the_tickets_are_still_issued(): void
    {
        $callback = $this->orderAndPay(PaymentOutcome::Cancelled);
        app(ConfirmTicketPaymentInteractor::class)->execute($callback);

        // The buyer tried again on the same gateway session and paid.
        $paid = ['outcome' => 'paid', 'amount' => '1500000'] + $callback;
        unset($paid['signature']);
        $paid['signature'] = $this->gateway->sign($paid);
        $order = app(ConfirmTicketPaymentInteractor::class)->execute($paid);

        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(2, $order->sale->tickets()->count());
    }

    #[Test]
    public function when_a_payment_arrives_for_a_declined_order_and_the_places_are_gone_then_it_is_marked_for_refund(): void
    {
        $callback = $this->orderAndPay(PaymentOutcome::Declined);
        app(ConfirmTicketPaymentInteractor::class)->execute($callback);
        $other = TicketSale::record($this->event, 'Amali', '0711234567', null, null, PaymentMethod::Cash, null, null, [[$this->couple, 1]], null);
        $other->save();
        $other->issueTickets();

        $paid = ['outcome' => 'paid', 'amount' => '1500000'] + $callback;
        unset($paid['signature']);
        $paid['signature'] = $this->gateway->sign($paid);

        $this->assertSame(OrderStatus::NeedsRefund, app(ConfirmTicketPaymentInteractor::class)->execute($paid)->status);
    }

    #[Test]
    public function when_a_declined_result_arrives_after_the_payment_then_the_paid_order_stands(): void
    {
        $paid = $this->orderAndPay();
        app(ConfirmTicketPaymentInteractor::class)->execute($paid);

        $declined = ['outcome' => 'declined', 'amount' => '0'] + $paid;
        unset($declined['signature']);
        $declined['signature'] = $this->gateway->sign($declined);

        $this->assertSame(OrderStatus::Paid, app(ConfirmTicketPaymentInteractor::class)->execute($declined)->status);
    }

    #[Test]
    public function when_the_app_tells_the_time_then_it_is_sri_lanka_time(): void
    {
        // Event times are typed as Sri Lanka times, so "now" must be Sri Lanka time too.
        $this->assertSame('Asia/Colombo', config('app.timezone'));
    }
}
