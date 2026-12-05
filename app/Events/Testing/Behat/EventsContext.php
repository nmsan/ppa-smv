<?php

declare(strict_types=1);

namespace App\Events\Testing\Behat;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventTask;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\Entities\TaskStatus;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\Behat\ModuleContext;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use Behat\Gherkin\Node\TableNode;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Events, ticket types and sales as they already are when a scenario starts.
 * Ids are remembered by the first word of the name, in lower case:
 * {event.dinner}, {type.couple}, {sale.ruwan} (the buyer). A sale's ticket
 * codes are remembered in order as {ticket.ruwan.1}, {ticket.ruwan.2}, and
 * their ids as {ticket.ruwan.1.id}.
 */
final class EventsContext extends ModuleContext
{
    /**
     * Columns: name, starts (date and time), venue, status (draft/on_sale/closed/held/cancelled),
     * capacity, admins (login emails, comma separated). Only name is required.
     *
     * @Given the following events exist:
     */
    public function theFollowingEventsExist(TableNode $events): void
    {
        foreach ($events->getHash() as $row) {
            $capacity = $this->blankToNull($row['capacity'] ?? null);
            $event = Event::plan(
                $row['name'],
                CarbonImmutable::parse($this->blankToNull($row['starts'] ?? null) ?? '2027-03-15 19:00'),
                $this->blankToNull($row['venue'] ?? null),
                null,
                null,
                $capacity === null ? null : (int) $capacity,
                $this->creator(),
            );
            $event->status = EventStatus::from($this->blankToNull($row['status'] ?? null) ?? 'draft');
            $event->save();

            foreach ($this->listOf($row['admins'] ?? '') as $email) {
                $admin = User::query()->where('email', $email)->firstOrFail();
                $event->admins()->attach($admin->id);
                $admin->assignRole(Role::EventAdmin->value);
            }

            $this->pages->remember('event.'.$this->key($row['name']), $event->id);
        }
    }

    /**
     * Columns: name, price (rupees), people, quantity, members only (yes), on sale (no).
     *
     * @Given the event :event has these ticket types:
     */
    public function theEventHasTheseTicketTypes(string $event, TableNode $types): void
    {
        $event = $this->event($event);
        foreach ($types->getHash() as $row) {
            $quantity = $this->blankToNull($row['quantity'] ?? null);
            $type = TicketType::define(
                $event,
                $row['name'],
                Money::fromCents((int) round((float) str_replace(',', '', $row['price']) * 100)),
                (int) ($this->blankToNull($row['people'] ?? null) ?? 1),
                $quantity === null ? null : (int) $quantity,
                ($row['members only'] ?? '') === 'yes',
            );
            $type->on_sale = ($row['on sale'] ?? 'yes') !== 'no';
            $type->save();

            $this->pages->remember('type.'.$this->key($row['name']), $type->id);
        }
    }

    /** @Given the event :event has a capacity of :capacity */
    public function theEventHasACapacityOf(string $event, int $capacity): void
    {
        $this->event($event)->forceFill(['capacity' => $capacity])->save();
    }

    /** @Given the event :event stops selling on :moment */
    public function theEventStopsSellingOn(string $event, string $moment): void
    {
        $this->event($event)->forceFill(['sales_close_at' => CarbonImmutable::parse($moment)])->save();
    }

    /**
     * Each row is one sale of one ticket type, paid in cash. Columns: buyer,
     * type (a ticket type's name), quantity (units), voided (a reason),
     * email, member (a membership number).
     *
     * @Given the following ticket sales exist for :event:
     */
    public function theFollowingTicketSalesExist(string $event, TableNode $sales): void
    {
        $event = $this->event($event);
        foreach ($sales->getHash() as $row) {
            $type = $event->ticketTypes()->where('name', $row['type'])->firstOrFail();
            $number = $this->blankToNull($row['member'] ?? null);
            $member = $number === null ? null : Member::query()->where('membership_number', $number)->firstOrFail();
            $sale = TicketSale::record($event, $row['buyer'], '0770000000', $this->blankToNull($row['email'] ?? null), $member, PaymentMethod::Cash, null, null,
                [[$type, (int) ($this->blankToNull($row['quantity'] ?? null) ?? 1)]], $this->creator());
            $sale->save();
            foreach ($sale->issueTickets() as $i => $ticket) {
                $this->pages->remember('ticket.'.$this->key($row['buyer']).'.'.($i + 1), $ticket->code);
                $this->pages->remember('ticket.'.$this->key($row['buyer']).'.'.($i + 1).'.id', $ticket->id);
            }

            if ($reason = $this->blankToNull($row['voided'] ?? null)) {
                $sale->void($reason, $this->creator());
            }

            $this->pages->remember('sale.'.$this->key($row['buyer']), $sale->id);
        }
    }

    /**
     * Orders bought online, as they stand once the gateway has answered.
     * Columns: buyer, email, phone, type, quantity, status (paid or
     * needs_refund). Remembered as {order.ruwan}, and the buyer's link code
     * as {order.ruwan.code}.
     *
     * @Given the following online orders exist for :event:
     */
    public function theFollowingOnlineOrdersExist(string $event, TableNode $orders): void
    {
        $event = $this->event($event);
        foreach ($orders->getHash() as $row) {
            $type = $event->ticketTypes()->where('name', $row['type'])->firstOrFail();
            $lines = [[$type, (int) ($this->blankToNull($row['quantity'] ?? null) ?? 1)]];
            $order = TicketOrder::place($event, $row['buyer'], $this->blankToNull($row['phone'] ?? null),
                $this->blankToNull($row['email'] ?? null), null, $lines, CarbonImmutable::now()->addMinutes(15));
            $order->payment_reference = 'FAKE-'.Str::upper(Str::random(8));

            if (($row['status'] ?? 'paid') === 'needs_refund') {
                $order->markNeedsRefund();
            } else {
                $sale = TicketSale::record($event, $order->buyer_name, $order->buyer_phone, $order->buyer_email, null,
                    PaymentMethod::Online, $order->payment_reference, null, $lines, null);
                $sale->save();
                $sale->issueTickets();
                $order->markPaid($sale);
            }
            $order->save();

            $this->pages->remember('order.'.$this->key($row['buyer']), $order->id);
            $this->pages->remember('order.'.$this->key($row['buyer']).'.code', $order->code);
        }
    }

    /**
     * Columns: member (full name of an existing member), responsibility, coordinator (yes).
     * Remembered as {committee.kamal}.
     *
     * @Given the event :event has this committee:
     */
    public function theEventHasThisCommittee(string $event, TableNode $people): void
    {
        $event = $this->event($event);
        foreach ($people->getHash() as $row) {
            $member = Member::query()->where('full_name', $row['member'])->firstOrFail();
            $place = EventCommitteeMember::query()->create([
                'event_id' => $event->id,
                'member_id' => $member->id,
                'responsibility' => $this->blankToNull($row['responsibility'] ?? null),
                'is_coordinator' => ($row['coordinator'] ?? '') === 'yes',
            ]);
            $this->pages->remember('committee.'.$this->key($row['member']), $place->id);
        }
    }

    /**
     * Columns: title, for (a committee member's full name), due (date), priority, status (to_do/doing/done).
     * Remembered by the title's first word: {task.confirm}.
     *
     * @Given the event :event has these tasks:
     */
    public function theEventHasTheseTasks(string $event, TableNode $tasks): void
    {
        $event = $this->event($event);
        foreach ($tasks->getHash() as $row) {
            $for = $this->blankToNull($row['for'] ?? null);
            $status = TaskStatus::from($this->blankToNull($row['status'] ?? null) ?? 'to_do');
            $task = EventTask::query()->create([
                'event_id' => $event->id,
                'title' => $row['title'],
                'assignee_id' => $for === null ? null : EventCommitteeMember::query()->where('event_id', $event->id)
                    ->whereHas('member', fn ($q) => $q->where('full_name', $for))->firstOrFail()->id,
                'due_on' => $this->blankToNull($row['due'] ?? null),
                'priority' => $this->blankToNull($row['priority'] ?? null) ?? 'normal',
                'status' => $status,
                'done_at' => $status === TaskStatus::Done ? CarbonImmutable::now() : null,
            ]);
            $this->pages->remember('task.'.$this->key($row['title']), $task->id);
        }
    }

    /**
     * The scheduled 07:00 run: event reminders and task reminders.
     *
     * @When the daily task reminders go out
     * @When the daily reminders go out
     */
    public function theDailyTaskRemindersGoOut(): void
    {
        Artisan::call('events:send-due-notices');
    }

    /** @Then I should get a :type file called :filename */
    public function iShouldGetAFileCalled(string $type, string $filename): void
    {
        $response = $this->pages->page();
        Assert::assertSame(200, $response->getStatusCode(), $this->pages->describePage());
        Assert::assertStringStartsWith($type, (string) $response->headers->get('Content-Type'));
        // Symfony quotes the name only when it has to; either form names the same file.
        Assert::assertMatchesRegularExpression('/filename="?'.preg_quote($filename, '/').'"?(;|$)/', (string) $response->headers->get('Content-Disposition'));
        Assert::assertNotSame('', $this->downloaded());
    }

    /** @Then the download should contain :text */
    public function theDownloadShouldContain(string $text): void
    {
        Assert::assertStringContainsString($this->pages->fill($text), $this->downloaded());
    }

    /** @Then the download should not contain :text */
    public function theDownloadShouldNotContain(string $text): void
    {
        Assert::assertStringNotContainsString($this->pages->fill($text), $this->downloaded());
    }

    private function downloaded(): string
    {
        $response = $this->pages->page();

        return $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
    }

    /**
     * Mail goes to Laravel's array mailer in scenarios, so what was sent can be read back.
     *
     * @Then an email with the tickets :numbers should have gone to :address
     */
    public function anEmailWithTheTicketsShouldHaveGoneTo(string $numbers, string $address): void
    {
        $sent = $this->sentEmails();
        Assert::assertNotEmpty($sent, 'No email was sent.');
        $email = end($sent);

        Assert::assertSame([$address], array_map(fn (Address $a) => $a->getAddress(), $email->getTo()));
        $attachments = $email->getAttachments();
        Assert::assertCount(1, $attachments, 'The email should carry one PDF.');
        Assert::assertSame('application/pdf', $attachments[0]->getContentType());
        foreach ($this->listOf($numbers) as $number) {
            Assert::assertStringContainsString($number, (string) $email->getHtmlBody());
        }
    }

    /** @Then an email :subject should have gone to :address */
    public function anEmailShouldHaveGoneTo(string $subject, string $address): void
    {
        $matching = array_filter($this->sentEmails(), fn (Email $e) => $e->getSubject() === $subject
            && in_array($address, array_map(fn (Address $a) => $a->getAddress(), $e->getTo()), true));
        Assert::assertNotEmpty($matching, "No email \"{$subject}\" went to {$address}.");
    }

    /** @Then no email :subject should have been sent */
    public function noEmailCalledShouldHaveBeenSent(string $subject): void
    {
        $matching = array_filter($this->sentEmails(), fn (Email $e) => $e->getSubject() === $subject);
        Assert::assertSame([], $matching, "An email \"{$subject}\" was sent.");
    }

    /** @Then the email should link to :path */
    public function theEmailShouldLinkTo(string $path): void
    {
        $sent = $this->sentEmails();
        Assert::assertNotEmpty($sent, 'No email was sent.');
        Assert::assertStringContainsString($path, (string) end($sent)->getHtmlBody());
    }

    /** @Then no email should have been sent */
    public function noEmailShouldHaveBeenSent(): void
    {
        Assert::assertSame([], $this->sentEmails());
    }

    /** @return list<Email> */
    private function sentEmails(): array
    {
        $transport = app('mail.manager')->mailer()->getSymfonyTransport();
        Assert::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport->messages()->map(fn (SentMessage $m) => $m->getOriginalMessage())->values()->all();
    }

    private function event(string $name): Event
    {
        return Event::query()->where('name', $name)->firstOrFail();
    }

    private function key(string $name): string
    {
        return Str::lower((string) strtok($name, ' '));
    }

    /** Someone to have recorded the set-up, who is not signed in during the scenario. */
    private function creator(): User
    {
        return User::query()->where('email', 'setup@ppa.test')->first()
            ?? User::factory()->create(['name' => 'Set-up', 'email' => 'setup@ppa.test']);
    }
}
