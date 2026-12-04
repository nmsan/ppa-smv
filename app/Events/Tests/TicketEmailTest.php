<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\Testing\FakeTicketMailer;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\Requests\SendSaleTicketsRequest;
use App\Events\UseCases\SendSaleTicketsInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Tickets go by email when they are issued; a failed email never undoes a sale. */
final class TicketEmailTest extends TestCase
{
    private Event $event;

    private TicketType $couple;

    private User $treasurer;

    private FakeTicketMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->couple = TicketType::define($this->event, 'Couple', Money::fromRupees(15000), 2, null, false);
        $this->couple->save();

        $this->mailer = new FakeTicketMailer;
        $this->app->instance(TicketMailer::class, $this->mailer);
    }

    private function sell(?string $email): TicketSale
    {
        return app(RecordTicketSaleInteractor::class)->execute($this->treasurer, $this->event->id, RecordTicketSaleRequest::from([
            'buyer_name' => 'Ruwan Dias',
            'buyer_phone' => '0771234567',
            'buyer_email' => $email,
            'payment_method' => 'cash',
            'lines' => [['ticket_type_id' => $this->couple->id, 'quantity' => 1]],
        ]));
    }

    #[Test]
    public function when_a_sale_has_an_email_then_the_tickets_go_to_it_as_one_pdf_with_a_link_each(): void
    {
        $sale = $this->sell('ruwan@example.test');

        $this->assertCount(1, $this->mailer->sent);
        $email = $this->mailer->sent[0];
        $this->assertSame('ruwan@example.test', $email->to);
        $this->assertSame('Dinner dance 2027 - Ruwan Dias.pdf', $email->pdfName);
        $this->assertSame(['T-0001', 'T-0002'], array_map(fn ($card) => $card->number, $email->tickets));
        $this->assertStringContainsString('/t/', $email->tickets[0]->url);
        $this->assertNotNull($sale->fresh()->tickets_sent_at);
    }

    #[Test]
    public function when_the_email_cannot_be_sent_then_the_sale_still_stands_and_is_not_marked_sent(): void
    {
        $this->mailer->failing = true;

        $sale = $this->sell('ruwan@example.test');

        $this->assertSame(2, $sale->tickets()->count());
        $this->assertNull($sale->fresh()->tickets_sent_at);
    }

    #[Test]
    public function when_sending_again_fails_then_the_seller_is_told(): void
    {
        $sale = $this->sell(null);
        $this->mailer->failing = true;

        $this->expectExceptionObject(EventsException::emailNotSent());
        app(SendSaleTicketsInteractor::class)->execute($this->treasurer, $sale->id, SendSaleTicketsRequest::from(['email' => 'ruwan@example.test']));
    }

    #[Test]
    public function when_sending_again_without_an_address_then_the_sale_email_is_used(): void
    {
        $sale = $this->sell('ruwan@example.test');

        app(SendSaleTicketsInteractor::class)->execute($this->treasurer, $sale->id, SendSaleTicketsRequest::from([]));

        $this->assertSame('ruwan@example.test', $this->mailer->sent[1]->to);
    }

    #[Test]
    public function when_tickets_are_marked_sent_then_nothing_else_on_the_sale_changes(): void
    {
        $sale = TicketSale::record($this->event, 'Ruwan', null, 'ruwan@example.test', null, PaymentMethod::Online, 'FAKE-1', null, [[$this->couple, 1]], null);
        $sale->save();
        $sale->issueTickets();

        $sale->markTicketsSent();
        $sale->save();

        $this->assertSame('2027-01-10 10:00', $sale->fresh()->tickets_sent_at->format('Y-m-d H:i'));
        $this->assertSame(PaymentMethod::Online, $sale->fresh()->payment_method);
    }
}
