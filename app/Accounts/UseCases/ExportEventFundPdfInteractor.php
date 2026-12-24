<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\Fund;
use App\Accounts\UseCases\Concerns\FindsEventFund;
use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** An event's fund as a PDF, for the committee. */
final readonly class ExportEventFundPdfInteractor
{
    use FindsEventFund;

    public function __construct(private AccountsAccess $access, private CashBook $book, private AccountsPdfRenderer $renderer) {}

    public function execute(User $user, string $eventId): DownloadFile
    {
        $event = $this->eventFor($user, $eventId);
        $fund = Fund::query()->where('event_id', $event->id)->first();
        $book = $fund === null ? ['rows' => [], 'total_in_cents' => 0, 'total_out_cents' => 0, 'balance_cents' => 0] : $this->book->fund($fund);

        $document = new BookDocument(
            title: $event->name,
            subtitle: 'Event fund · '.$event->starts_at->format('j F Y'),
            inLabel: 'In',
            outLabel: 'Out',
            broughtDownCents: 0,
            rows: array_map(fn (array $r) => [
                'date' => CarbonImmutable::parse($r['entered_on'])->format('j M Y'),
                'number' => $r['number'],
                'description' => trim($r['description'].($r['counterparty'] ? ' — '.$r['counterparty'] : '')),
                'in_cents' => $r['in_cents'],
                'out_cents' => $r['out_cents'],
                'balance_cents' => $r['balance_cents'],
            ], $book['rows']),
            totalInCents: $book['total_in_cents'],
            totalOutCents: $book['total_out_cents'],
            carriedDownCents: $book['balance_cents'],
            preparedBy: $user->name,
            preparedAt: CarbonImmutable::now()->format('j F Y, g:i a'),
        );

        return new DownloadFile(Str::slug($event->name).'-fund.pdf', 'application/pdf', $this->renderer->book($document));
    }
}
