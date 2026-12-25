<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\HandOverEquipmentRequest;
use App\IAM\Entities\Models\User;

/** Who has it now. The activity log keeps who had it before, and who said so. */
final readonly class HandOverEquipmentInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $itemId, HandOverEquipmentRequest $request): EquipmentItem
    {
        $this->access->ensureCanKeepBooks($user);
        $item = EquipmentItem::query()->find($itemId) ?? throw AccountsException::equipmentNotFound();
        if ($item->isDisposed()) {
            throw AccountsException::alreadyDisposed();
        }
        $item->update(['holder' => $request->holder, 'location' => $request->location ?? $item->location]);

        return $item;
    }
}
