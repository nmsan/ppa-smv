<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\PaymentMethod;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\MembershipPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posts the platform's money records that have no entry yet: those made before
 * this phase, or while the books were not yet open, dated on or after the
 * opening. Nobody recorded which cash or bank account they went to, so they go
 * to "To be placed" (online sales to the payment provider) and the treasurer
 * moves them to where they really are. Voided records and unverified expenses
 * are left out. Safe to run again: a record already in the books is skipped.
 */
final readonly class PlatformBackfill
{
    public function __construct(private Books $books, private PlatformPostings $postings) {}

    /** @return array{fees: int, contributions: int, ticket_sales: int, expenses: int} */
    public function pending(): array
    {
        $opening = $this->books->opening();
        if ($opening === null) {
            return ['fees' => 0, 'contributions' => 0, 'ticket_sales' => 0, 'expenses' => 0];
        }
        $from = $opening->entered_on->toDateString();

        return [
            'fees' => $this->unposted(MembershipPayment::query()->where('received_on', '>=', $from))->count(),
            'contributions' => $this->unposted($this->contributions($from))->count(),
            'ticket_sales' => $this->unposted($this->sales($from))->count(),
            'expenses' => $this->unposted($this->expenses($from))->count(),
        ];
    }

    /** @return array{posted: int, skipped: list<string>} */
    public function run(?User $by): array
    {
        $opening = $this->books->opening();
        if ($opening === null) {
            throw AccountsException::needsOpening();
        }
        $from = $opening->entered_on->toDateString();
        $unplaced = LedgerAccount::byCode('to-be-placed');
        $provider = LedgerAccount::byCode('provider');
        $posted = 0;
        $skipped = [];

        $each = function (Collection $records, callable $post, string $what) use (&$posted, &$skipped): void {
            foreach ($records as $record) {
                try {
                    DB::transaction(fn () => $post($record));
                    $posted++;
                } catch (AccountsException $e) {
                    $skipped[] = "{$what} {$record->getKey()}: {$e->getMessage()}";
                }
            }
        };

        $each($this->unposted(MembershipPayment::query()->where('received_on', '>=', $from)->with('member')->orderBy('received_on'))->get(),
            fn (MembershipPayment $p) => $this->postings->postFee($p, $by, $unplaced), 'Membership fee');
        $each($this->unposted($this->contributions($from)->with(['supporter', 'event'])->orderBy('received_on'))->get(),
            fn (Contribution $c) => $this->postings->postContribution($c, $by, $unplaced), 'Contribution');
        $each($this->unposted($this->sales($from)->with('event')->orderBy('created_at'))->get(),
            fn (TicketSale $s) => $this->postings->postTicketSale($s, $by, $s->payment_method === PaymentMethod::Online ? $provider : $unplaced), 'Ticket sale');
        $each($this->unposted($this->expenses($from)->with('event')->orderBy('spent_on'))->get(),
            fn (EventExpense $e) => $this->postings->postExpense($e, $by, $unplaced), 'Event expense');

        return ['posted' => $posted, 'skipped' => $skipped];
    }

    /** @return Builder<Contribution> */
    private function contributions(string $from): Builder
    {
        return Contribution::query()->whereNull('voided_at')
            ->where(fn (Builder $q) => $q->where('received_on', '>=', $from)->orWhere(fn (Builder $q) => $q->whereNull('received_on')->where('created_at', '>=', $from)));
    }

    /** @return Builder<TicketSale> */
    private function sales(string $from): Builder
    {
        return TicketSale::query()->whereNull('voided_at')->where('created_at', '>=', $from)->where('created_at', '<', CarbonImmutable::tomorrow());
    }

    /** @return Builder<EventExpense> */
    private function expenses(string $from): Builder
    {
        return EventExpense::query()->whereNull('voided_at')->whereNotNull('verified_at')->where('spent_on', '>=', $from);
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function unposted(Builder $query): Builder
    {
        $model = $query->getModel();

        return $query->whereNotIn($model->getQualifiedKeyName(), JournalLine::query()->where('source_type', $model->getMorphClass())->select('source_id'));
    }
}
