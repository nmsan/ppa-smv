<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\MoneyKind;
use App\Events\Entities\ExpenseCategory;
use App\IAM\Entities\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One account in the chart of accounts. The chart is seeded and fixed; the
 * treasurer can add money accounts (another bank account, a person holding
 * cash) and rename or retire them. An account that has lines is never
 * deleted, only made inactive.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property AccountGroup $group
 * @property ?MoneyKind $kind
 * @property ?ExpenseCategory $expense_category
 * @property ?int $holder_id
 * @property ?string $details
 * @property bool $active
 * @property int $position
 * @property-read ?User $holder
 */
class LedgerAccount extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'group' => AccountGroup::class,
            'kind' => MoneyKind::class,
            'expense_category' => ExpenseCategory::class,
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            $account->name = trim((string) preg_replace('/\s+/', ' ', (string) $account->name));
            if (($account->group === AccountGroup::Money) !== ($account->kind !== null)) {
                throw new \LogicException('Only money accounts have a kind, and every money account has one.');
            }
            if ($account->holder_id !== null && $account->kind !== MoneyKind::Cash) {
                throw new \LogicException('Only a cash account is held by a person.');
            }
        });

        static::deleting(fn () => throw new \LogicException('Accounts are made inactive, never deleted.'));
    }

    public static function byCode(string $code): self
    {
        return self::query()->where('code', $code)->firstOrFail();
    }

    public function isMoney(): bool
    {
        return $this->group === AccountGroup::Money;
    }

    public function isCash(): bool
    {
        return $this->kind === MoneyKind::Cash;
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /** @param  Builder<self>  $query */
    public function scopeInGroup(Builder $query, AccountGroup ...$groups): void
    {
        $query->whereIn('group', array_map(fn (AccountGroup $g) => $g->value, $groups))->orderBy('position')->orderBy('name');
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
