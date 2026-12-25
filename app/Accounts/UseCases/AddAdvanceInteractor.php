<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\AdvanceRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A supplier the association has agreed with: what for, the fee agreed (the
 * commitment) and, for one paid before the books were opened, what they
 * still held then. Advances are then paid against it.
 */
final readonly class AddAdvanceInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private OwnBalances $balances,
        private PaymentApprovals $approvals,
        private Books $books,
    ) {}

    public function execute(User $user, AdvanceRequest $request): SupplierAdvance
    {
        $this->access->ensureCanKeepBooks($user);
        $fund = $this->resolve->purpose($request->fundId, $request->eventId);
        if ($request->agreedCents() === 0) {
            throw AccountsException::amountNeeded('agreed');
        }
        if ($request->inOpeningCents() > 0 && $this->books->opening() === null) {
            throw AccountsException::needsOpening();
        }

        return DB::transaction(function () use ($user, $request, $fund): SupplierAdvance {
            $this->balances->ensureOpeningCovers(SupplierAdvance::class, $request->inOpeningCents());

            return SupplierAdvance::query()->create([
                'supplier' => $request->supplier,
                'description' => $request->description,
                'fund_id' => $fund->id,
                'agreed_cents' => $request->agreedCents(),
                'agreed_on' => $request->agreedOn,
                'in_opening_cents' => $request->inOpeningCents(),
                'evidence_path' => $this->approvals->store($request->evidence),
                'recorded_by' => $user->id,
            ]);
        });
    }
}
