<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\VoidTicketSaleRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class VoidTicketSaleInteractor
{
    public function __construct(private EventAccess $access, private PlatformPostings $postings) {}

    public function execute(User $user, string $saleId, VoidTicketSaleRequest $request): TicketSale
    {
        if (! $this->access->canVoidSales($user)) {
            throw EventsException::onlyTreasurerVoids();
        }

        return DB::transaction(function () use ($user, $saleId, $request): TicketSale {
            $sale = TicketSale::query()->lockForUpdate()->find($saleId) ?? throw EventsException::saleNotFound();
            $sale->void($request->reason, $user);
            $this->postings->voided($sale, $user, $request->reason);

            return $sale;
        });
    }
}
