<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Events\Entities\Models\TicketOrder;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\RecordRefundRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Records that a late online payment was refunded. The order row is locked, so it is recorded once. */
final readonly class RecordRefundInteractor
{
    public function __construct(private EventAccess $access, private PlatformPostings $postings) {}

    public function execute(User $user, string $orderId, RecordRefundRequest $request): TicketOrder
    {
        if (! $this->access->canRefund($user)) {
            throw EventsException::onlyTreasurerRefunds();
        }

        return DB::transaction(function () use ($user, $orderId, $request): TicketOrder {
            $order = TicketOrder::query()->lockForUpdate()->find($orderId) ?? throw EventsException::orderNotFound();
            $order->markRefunded($user, $request->reference, $request->note);
            $order->save();
            $this->postings->refund($order, $user, $request->moneyAccountId);

            return $order;
        });
    }
}
