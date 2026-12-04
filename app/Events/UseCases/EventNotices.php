<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Responses\NoticeEmail;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells ticket holders and the event's admins when an event is cancelled or
 * moved. Each person is told once per change, even if they bought several
 * times or the button is pressed twice. Buyers without an email are logged
 * as not reached, with their phone, so someone can call them.
 */
final readonly class EventNotices
{
    public function __construct(private EventNotifier $notifier) {}

    public function eventCancelled(Event $event): void
    {
        $when = $event->starts_at->format('l j F Y');
        $this->tell($event, EventNotice::CANCELLED, 'cancelled', "Cancelled: {$event->name}", [
            "We are sorry to tell you that {$event->name} on {$when} has been cancelled.",
            'Reason: '.$event->cancel_reason,
            'If you paid for tickets, the treasurer will contact you about your refund. Your tickets can no longer be used.',
        ]);
    }

    public function eventRescheduled(Event $event, CarbonImmutable $oldStartsAt, ?string $oldVenue): void
    {
        $now = $event->starts_at->format('l j F Y, g:i a').($event->venue === null ? '' : ' at '.$event->venue);
        $before = $oldStartsAt->format('l j F Y, g:i a').($oldVenue === null ? '' : ' at '.$oldVenue);
        $this->tell($event, EventNotice::RESCHEDULED, $event->starts_at->format('Y-m-d H:i').'|'.$event->venue, "Changed: {$event->name}", [
            "{$event->name} has moved.",
            "It is now on {$now}. It was on {$before}.",
            'Your tickets are still valid. If you can no longer come, please contact the committee.',
        ]);
    }

    /** @param  list<string>  $paragraphs */
    private function tell(Event $event, string $kind, string $batch, string $subject, array $paragraphs): void
    {
        foreach ($this->recipients($event) as $person) {
            $already = EventNotice::query()
                ->where(['event_id' => $event->id, 'kind' => $kind, 'batch' => $batch])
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
                } catch (Throwable $e) {
                    $log->failed_reason = Str::limit($e->getMessage(), 250);
                }
            }
            $log->save();
        }
    }

    /**
     * Buyers of sales that still count, one per email address, then the
     * event's admins who are not already on the list.
     *
     * @return list<array{name: string, email: ?string, phone: ?string}>
     */
    private function recipients(Event $event): array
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

        foreach ($event->admins()->get(['users.name', 'users.email']) as $admin) {
            /** @var User $admin */
            $email = mb_strtolower($admin->email);
            if (! isset($seen[$email])) {
                $seen[$email] = true;
                $people[] = ['name' => $admin->name, 'email' => $email, 'phone' => null];
            }
        }

        return $people;
    }
}
