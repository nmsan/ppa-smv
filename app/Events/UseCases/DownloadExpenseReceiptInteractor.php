<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventMoney;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Responses\TicketFile;
use App\IAM\Entities\Models\User;

/** An expense's receipt, for those who manage the event. Receipts are never public. */
final readonly class DownloadExpenseReceiptInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access, private ReceiptStore $receipts) {}

    public function execute(User $user, string $eventId, string $expenseId): TicketFile
    {
        $expense = $this->expense($this->managedEvent($user, $eventId), $expenseId);
        $path = $expense->receipt_path ?? throw EventsException::noReceipt();

        $name = 'receipt-'.$expense->spent_on->toDateString().'.'.(pathinfo($path, PATHINFO_EXTENSION) ?: 'bin');

        return new TicketFile($name, $this->receipts->mimeType($path), $this->receipts->read($path));
    }
}
