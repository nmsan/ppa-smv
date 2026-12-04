<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\ListMemberTicketsInteractor;
use App\Events\UseCases\Requests\StartTicketOrderRequest;
use App\Events\UseCases\StartTicketOrderInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Which purchases count as a member's own, for their membership page. */
final class MemberTicketsTest extends TestCase
{
    private Event $event;

    private TicketType $couple;

    private User $login;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->login = User::factory()->create();
        $this->member = Member::factory()->create(['user_id' => $this->login->id, 'email' => 'kasun@example.test', 'status' => MembershipStatus::Active]);
        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), null, null, null, null, $this->login);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->couple = TicketType::define($this->event, 'Couple', Money::fromRupees(15000), 2, null, false);
        $this->couple->save();
    }

    private function order(): TicketOrder
    {
        app(StartTicketOrderInteractor::class)->execute($this->login, $this->event->id, StartTicketOrderRequest::from([
            'buyer_name' => 'Kasun Perera',
            'buyer_email' => 'someone@example.test',
            'lines' => [['ticket_type_id' => $this->couple->id, 'quantity' => 1]],
        ]));

        return TicketOrder::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function when_a_member_orders_while_signed_in_then_the_order_is_theirs(): void
    {
        $this->assertSame($this->member->id, $this->order()->member_id);
    }

    #[Test]
    public function when_a_lapsed_member_orders_while_signed_in_then_the_order_is_not_linked_to_them(): void
    {
        $this->member->forceFill(['status' => MembershipStatus::Lapsed])->saveQuietly();

        $this->assertNull($this->order()->member_id);
    }

    #[Test]
    public function when_tickets_went_to_the_member_email_in_other_capitals_then_they_are_the_members(): void
    {
        $sale = TicketSale::record($this->event, 'Kasun', null, 'Kasun@Example.TEST', null, PaymentMethod::Cash, null, null, [[$this->couple, 1]], null);
        $sale->save();
        $sale->issueTickets();

        $events = app(ListMemberTicketsInteractor::class)->execute($this->member->id);

        $this->assertCount(2, $events[0]['tickets']);
    }
}
