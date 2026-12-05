<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use Carbon\CarbonImmutable;

/**
 * Reminds ticket holders two days before an event and on its morning. Run
 * daily by the scheduled command; each reminder goes to each person once,
 * so running it again the same day sends nothing new.
 */
final readonly class SendEventRemindersInteractor
{
    public function __construct(private EventNotices $notices) {}

    /** @return array{two_days: int, today: int} people reminded */
    public function execute(): array
    {
        $today = CarbonImmutable::today();
        $selling = fn () => Event::query()->whereIn('status', [EventStatus::OnSale->value, EventStatus::Closed->value]);

        $twoDays = 0;
        foreach ($selling()->whereDate('starts_at', $today->addDays(2)->toDateString())->get() as $event) {
            $twoDays += $this->notices->remind($event, 'two_days');
        }

        $onTheDay = 0;
        foreach ($selling()->whereDate('starts_at', $today->toDateString())->where('starts_at', '>', CarbonImmutable::now())->get() as $event) {
            $onTheDay += $this->notices->remind($event, 'today');
        }

        return ['two_days' => $twoDays, 'today' => $onTheDay];
    }
}
