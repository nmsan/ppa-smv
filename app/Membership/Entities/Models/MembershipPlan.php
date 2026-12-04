<?php

declare(strict_types=1);

namespace App\Membership\Entities\Models;

use App\Foundation\Entities\Money;
use App\Membership\Entities\MembershipCategory;
use App\Membership\UseCases\Exceptions\MembershipException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of paid membership people can ask for (annual or life) and its fee.
 * There is one plan per category; the treasurer sets the name and fee, and
 * can stop new requests for a plan by switching it off. Honorary membership
 * has no plan: the committee gives it.
 *
 * @property string $id
 * @property MembershipCategory $category
 * @property string $name
 * @property ?string $name_si
 * @property int $fee_cents
 * @property bool $active
 */
class MembershipPlan extends Model
{
    use HasUlids;

    protected $table = 'membership_plans';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'category' => MembershipCategory::class,
            'fee_cents' => 'integer',
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public static function for(MembershipCategory $category): ?self
    {
        return $category === MembershipCategory::Honorary ? null : self::query()->where('category', $category)->first();
    }

    public function change(string $name, ?string $nameSi, Money $fee, bool $active): void
    {
        if (trim($name) === '') {
            throw MembershipException::planNeedsName();
        }
        if (! $fee->isPositive()) {
            throw MembershipException::amountMustBePositive('fee');
        }

        $this->name = trim($name);
        $this->name_si = $nameSi === null || trim($nameSi) === '' ? null : trim($nameSi);
        $this->fee_cents = $fee->cents;
        $this->active = $active;
    }

    public function fee(): Money
    {
        return Money::fromCents($this->fee_cents);
    }

    /** Annual membership is paid every year; life membership once. */
    public function isRecurring(): bool
    {
        return $this->category === MembershipCategory::Annual;
    }
}
