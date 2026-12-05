<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Responses\ReportTable;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Str;

/**
 * One of an event's lists as a spreadsheet. Names only: no NICs, phones or
 * emails, so a list can be handed to the people at the gate.
 */
final readonly class ExportEventReportInteractor
{
    use FindsManagedEvent;

    public const REPORTS = ['participants', 'no-shows', 'sales', 'expenses', 'sponsors'];

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $report): ReportTable
    {
        $event = $this->managedEvent($user, $eventId);
        $file = Str::slug($event->name).'-'.$report.'.csv';

        return match ($report) {
            'participants' => new ReportTable($file, ['Ticket', 'Type', 'Name', 'Bought by', 'Admitted at'], $this->participants($event, false)),
            'no-shows' => new ReportTable($file, ['Ticket', 'Type', 'Name', 'Bought by', 'Admitted at'], $this->participants($event, true)),
            'sales' => new ReportTable($file, ['Date', 'Buyer', 'Paid by', 'Reference', 'People', 'Total', 'Voided'], $this->sales($event)),
            'expenses' => new ReportTable($file, ['Date', 'Category', 'Paid to', 'Description', 'Amount', 'Verified', 'Voided'], $this->expenses($event)),
            'sponsors' => new ReportTable($file, ['Received', 'Supporter', 'Type', 'Anonymous', 'Amount', 'Reference', 'Voided'], $this->sponsors($event)),
            default => throw EventsException::reportNotFound(),
        };
    }

    /** @return list<list<string>> */
    private function participants(Event $event, bool $noShowsOnly): array
    {
        return Ticket::query()->where('event_id', $event->id)->valid()
            ->when($noShowsOnly, fn ($q) => $q->whereNull('admitted_at'))
            ->with(['type:id,name', 'sale:id,buyer_name'])->orderBy('number')->get()
            ->map(fn (Ticket $t) => [
                $t->label(),
                $t->type->name,
                $t->holder_name ?? '',
                $t->sale->buyer_name,
                $t->admitted_at?->format('Y-m-d H:i') ?? '',
            ])->values()->all();
    }

    /** @return list<list<string>> */
    private function sales(Event $event): array
    {
        return TicketSale::query()->where('event_id', $event->id)->withCount(['tickets' => fn ($q) => $q->whereNull('cancelled_at')])
            ->orderBy('created_at')->get()
            ->map(fn (TicketSale $s) => [
                $s->created_at->format('Y-m-d H:i'),
                $s->buyer_name,
                $s->payment_method->label(),
                $s->reference ?? '',
                (string) $s->getAttribute('tickets_count'),
                self::amount($s->total_cents),
                $s->void_reason ?? '',
            ])->values()->all();
    }

    /** @return list<list<string>> */
    private function expenses(Event $event): array
    {
        return EventExpense::query()->where('event_id', $event->id)->orderBy('spent_on')->orderBy('created_at')->get()
            ->map(fn (EventExpense $e) => [
                $e->spent_on->toDateString(),
                $e->category->label(),
                $e->payee,
                $e->description,
                self::amount($e->amount_cents),
                $e->verified_at === null ? 'No' : 'Yes',
                $e->void_reason ?? '',
            ])->values()->all();
    }

    /** @return list<list<string>> */
    private function sponsors(Event $event): array
    {
        if ($event->fundraising_event_id === null) {
            return [];
        }

        return Contribution::query()->where('event_id', $event->fundraising_event_id)->with('supporter:id,name')
            ->orderBy('received_on')->orderBy('created_at')->get()
            ->map(fn (Contribution $c) => [
                $c->received_on?->toDateString() ?? '',
                $c->supporter?->name ?? '',
                $c->type->label(),
                $c->anonymous ? 'Yes' : 'No',
                self::amount($c->amount_cents),
                (string) ($c->getAttribute('reference') ?? ''),
                $c->void_reason ?? '',
            ])->values()->all();
    }

    /** Plain rupees with two decimals, so spreadsheets add them up. */
    private static function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
