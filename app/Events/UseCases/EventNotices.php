<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\EventTask;
use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Responses\NoticeEmail;
use App\Foundation\Entities\Money;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells ticket holders and the event's admins when an event is cancelled or
 * moved, and committee members about their tasks. Each person is told once
 * per change, even if they bought several times, the button is pressed twice
 * or the daily reminders run again. People without an email are logged as
 * not reached, with their phone, so someone can call them.
 */
final readonly class EventNotices
{
    public function __construct(private EventNotifier $notifier) {}

    public function eventCancelled(Event $event): void
    {
        $when = $event->starts_at->format('l j F Y');
        $this->tell($event, $this->ticketHoldersAndAdmins($event), EventNotice::CANCELLED, 'cancelled', "Cancelled: {$event->name}", [
            "We are sorry to tell you that {$event->name} on {$when} has been cancelled.",
            'Reason: '.$event->cancel_reason,
            'If you paid for tickets, the treasurer will contact you about your refund. Your tickets can no longer be used.',
        ]);
    }

    public function eventRescheduled(Event $event, CarbonImmutable $oldStartsAt, ?string $oldVenue): void
    {
        $now = $event->starts_at->format('l j F Y, g:i a').($event->venue === null ? '' : ' at '.$event->venue);
        $before = $oldStartsAt->format('l j F Y, g:i a').($oldVenue === null ? '' : ' at '.$oldVenue);
        $this->tell($event, $this->ticketHoldersAndAdmins($event), EventNotice::RESCHEDULED, $event->starts_at->format('Y-m-d H:i').'|'.$event->venue, "Changed: {$event->name}", [
            "{$event->name} has moved.",
            "It is now on {$now}. It was on {$before}.",
            'Your tickets are still valid. If you can no longer come, please contact the committee.',
        ]);
    }

    public function taskAssigned(EventTask $task): void
    {
        $this->tellAssignee($task, EventNotice::TASK_ASSIGNED, $task->assignee_id ?? '', "New task: {$task->title}", [
            "You have been given a task for {$task->event->name}: {$task->title}.",
            ...$this->taskLines($task),
        ]);
    }

    public function taskDueTomorrow(EventTask $task): void
    {
        $this->tellAssignee($task, EventNotice::TASK_DUE, $task->due_on?->toDateString() ?? '', "Due tomorrow: {$task->title}", [
            "Your task for {$task->event->name} is due tomorrow: {$task->title}.",
            ...$this->taskLines($task),
        ]);
    }

    public function taskOverdue(EventTask $task): void
    {
        $this->tellAssignee($task, EventNotice::TASK_OVERDUE, $task->due_on?->toDateString() ?? '', "Overdue: {$task->title}", [
            "Your task for {$task->event->name} was due on {$task->due_on?->format('l j F')} and is not done yet: {$task->title}.",
            'If you need help or more time, tell the event coordinator.',
            ...$this->taskLines($task),
        ]);

        // The event's admins hear too, so a task nobody is doing does not stay hidden.
        $who = $task->assignee?->member?->full_name;
        $this->tell($task->event, $this->admins($task->event), EventNotice::TASK_OVERDUE, $task->id.'|'.($task->due_on?->toDateString() ?? ''),
            "Overdue: {$task->title}", array_values(array_filter([
                "A task for {$task->event->name} was due on {$task->due_on?->format('l j F')} and is not done yet: {$task->title}.",
                $who === null ? null : "It is with {$who}.",
                'See all the tasks: '.url('/admin/events/'.$task->event_id.'/tasks'),
            ])));
    }

    /** The treasurer checks an expense someone else entered against its receipt. */
    public function expenseToVerify(EventExpense $expense): void
    {
        $event = $expense->event;
        $amount = Money::fromCents($expense->amount_cents)->format();
        $treasurers = User::query()->role(Role::Treasurer->value)->orderBy('name')->get(['name', 'email'])
            ->map(fn (User $u) => ['name' => $u->name, 'email' => mb_strtolower($u->email), 'phone' => null])->values()->all();

        $this->tell($event, $treasurers, EventNotice::EXPENSE_TO_VERIFY, $expense->id, "Expense to verify: {$event->name}", array_values(array_filter([
            "{$expense->enteredBy?->name} entered an expense of {$amount} for {$event->name}: {$expense->description}.",
            "Paid to {$expense->payee} on {$expense->spent_on->format('j F Y')}.",
            $expense->receipt_path === null ? 'There is no receipt with it.' : 'The receipt is attached to it in the app.',
            'Check and verify it: '.url('/admin/events/'.$event->id.'/money'),
        ])));
    }

    /**
     * Tells members that tickets are on sale. Each member hears once, whichever
     * audience they were in when it went out.
     *
     * @param  list<array{name: string, email: ?string, phone: ?string}>  $members
     * @return int how many were told now
     */
    public function announce(Event $event, array $members, string $audience, ?string $message): int
    {
        $when = $event->starts_at->format('l j F Y, g:i a').($event->venue === null ? '' : ' at '.$event->venue);

        return $this->tell($event, $members, EventNotice::ANNOUNCED, $audience, "Tickets on sale: {$event->name}", array_values(array_filter([
            "Tickets for {$event->name} are on sale now.",
            "It is on {$when}.",
            $message,
            $event->description === null ? null : Str::limit($event->description, 600),
            'Get your tickets: '.url('/events/'.$event->id.'/tickets'),
        ])), onceForKind: true);
    }

    /** @param  'two_days'|'today'  $when */
    public function remind(Event $event, string $when): int
    {
        $time = $event->starts_at->format('g:i a').($event->venue === null ? '' : ' at '.$event->venue);
        [$subject, $first] = $when === 'today'
            ? ["Today: {$event->name}", "{$event->name} is today, from {$time}."]
            : ["Reminder: {$event->name} on {$event->starts_at->format('l j F')}", "{$event->name} is on {$event->starts_at->format('l j F')}, from {$time}."];

        return $this->tell($event, $this->ticketHolders($event), EventNotice::REMINDER, $when, $subject, [
            $first,
            'Bring your tickets, on your phone or printed. Each ticket has a code that is scanned at the entrance.',
            'We look forward to seeing you.',
        ]);
    }

    /** Thanks a sponsor or donor for what they gave toward the event. Supporters without an email are not chased. */
    public function thankSupporter(Event $event, Contribution $contribution): void
    {
        $supporter = $contribution->supporter;
        if ($supporter === null || $supporter->email === null) {
            return;
        }
        $what = $contribution->type === ContributionType::Sponsorship ? 'sponsorship' : 'donation';
        $amount = Money::fromCents($contribution->amount_cents)->format();

        $this->tell($event, [['name' => $supporter->contact_name ?? $supporter->name, 'email' => $supporter->email, 'phone' => $supporter->phone]],
            EventNotice::THANKS, $contribution->id, "Thank you for supporting {$event->name}", array_values(array_filter([
                "Thank you for your {$what} of {$amount} toward {$event->name}.",
                'Your support helps the association and the school. We look forward to seeing you there.',
                $contribution->reference === null ? null : "Our reference: {$contribution->reference}.",
            ])));
    }

    /** @param  list<string>  $paragraphs */
    private function tellAssignee(EventTask $task, string $kind, string $batch, string $subject, array $paragraphs): void
    {
        $member = $task->assignee?->member;
        if ($member === null) {
            return;
        }
        $email = trim((string) $member->email);
        $person = ['name' => $member->full_name, 'email' => $email === '' ? null : mb_strtolower($email), 'phone' => $member->phone];

        // One task's notices are told apart by the task, so the same reminder can go out for each of someone's tasks.
        $this->tell($task->event, [$person], $kind, $task->id.'|'.$batch, $subject, $paragraphs);
    }

    /** @return list<string> */
    private function taskLines(EventTask $task): array
    {
        return array_values(array_filter([
            $task->due_on === null ? null : 'Due: '.$task->due_on->format('l j F Y').'.',
            $task->details,
            'Mark it as started or done on your membership page: '.url('/my-membership'),
        ]));
    }

    /**
     * @param  list<array{name: string, email: ?string, phone: ?string}>  $recipients
     * @param  list<string>  $paragraphs
     */
    private function tell(Event $event, array $recipients, string $kind, string $batch, string $subject, array $paragraphs, bool $onceForKind = false): int
    {
        $told = 0;
        foreach ($recipients as $person) {
            $already = EventNotice::query()
                ->where(['event_id' => $event->id, 'kind' => $kind])
                ->when(! $onceForKind, fn ($q) => $q->where('batch', $batch))
                ->where(fn ($q) => $person['email'] === null
                    ? $q->whereNull('recipient_email')->where('recipient_name', $person['name'])->where('recipient_phone', $person['phone'])
                    : $q->where('recipient_email', $person['email']))
                ->exists();
            if ($already) {
                continue;
            }

            $log = new EventNotice([
                'event_id' => $event->id,
                'kind' => $kind,
                'batch' => $batch,
                'recipient_name' => $person['name'],
                'recipient_email' => $person['email'],
                'recipient_phone' => $person['phone'],
            ]);

            if ($person['email'] === null) {
                $log->failed_reason = 'No email address';
            } else {
                try {
                    $this->notifier->send(new NoticeEmail($person['email'], $person['name'], $subject, $event->name,
                        $event->starts_at, $event->venue, $paragraphs));
                    $log->sent_at = CarbonImmutable::now();
                    $told++;
                } catch (Throwable $e) {
                    $log->failed_reason = Str::limit($e->getMessage(), 250);
                }
            }
            $log->save();
        }

        return $told;
    }

    /**
     * Buyers of sales that still count, one per email address, then the
     * event's admins who are not already on the list.
     *
     * @return list<array{name: string, email: ?string, phone: ?string}>
     */
    private function ticketHoldersAndAdmins(Event $event): array
    {
        $people = $this->ticketHolders($event);
        $seen = array_flip(array_filter(array_column($people, 'email')));
        foreach ($this->admins($event) as $admin) {
            if (! isset($seen[$admin['email']])) {
                $seen[$admin['email']] = true;
                $people[] = $admin;
            }
        }

        return $people;
    }

    /**
     * Buyers of sales that still count, one per email address (or per name
     * and phone when they gave no email).
     *
     * @return list<array{name: string, email: ?string, phone: ?string}>
     */
    private function ticketHolders(Event $event): array
    {
        $people = [];
        $seen = [];
        $sales = TicketSale::query()->where('event_id', $event->id)->whereNull('voided_at')->orderBy('created_at')->get();
        foreach ($sales as $sale) {
            $email = $sale->buyer_email === null ? null : mb_strtolower(trim($sale->buyer_email));
            $key = $email ?? 'phone:'.$sale->buyer_name.'|'.$sale->buyer_phone;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $people[] = ['name' => $sale->buyer_name, 'email' => $email, 'phone' => $sale->buyer_phone];
        }

        return $people;
    }

    /** @return list<array{name: string, email: string, phone: null}> */
    private function admins(Event $event): array
    {
        return $event->admins()->orderBy('users.name')->get(['users.name', 'users.email'])
            ->map(fn (User $u) => ['name' => $u->name, 'email' => mb_strtolower($u->email), 'phone' => null])->values()->all();
    }
}
