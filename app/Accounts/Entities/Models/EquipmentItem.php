<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\Entities\Models\Concerns\KeepsOwnBalance;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something the association owns and keeps: a camera, the projector, the
 * chairs. Who holds it is kept here and every change is logged. Equipment
 * above the agreed amount is on the balance sheet (on_books) at what it
 * cost; cheaper things were spent when bought and are listed only so they
 * are not lost.
 *
 * @property string $id
 * @property string $name
 * @property ?string $description
 * @property ?string $serial_number
 * @property ?CarbonImmutable $acquired_on
 * @property ?int $cost_cents
 * @property bool $on_books
 * @property int $in_opening_cents
 * @property ?string $holder
 * @property ?string $location
 * @property ?CarbonImmutable $disposed_on
 * @property ?string $disposal_note
 * @property ?int $recorded_by
 */
class EquipmentItem extends Model implements KeepsOwnBalance
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'immutable_date',
            'disposed_on' => 'immutable_date',
            'cost_cents' => 'integer',
            'in_opening_cents' => 'integer',
            'on_books' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->name = trim((string) preg_replace('/\s+/', ' ', $item->name));
        });
        static::deleting(fn () => throw new \LogicException('Equipment is disposed of, never deleted.'));
    }

    public static function accountCode(): string
    {
        return 'equipment';
    }

    public function isDisposed(): bool
    {
        return $this->disposed_on !== null;
    }

    /** @param  Builder<self>  $query */
    public function scopeKept(Builder $query): void
    {
        $query->whereNull('disposed_on');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return MorphMany<JournalLine, $this> */
    public function lines(): MorphMany
    {
        return $this->morphMany(JournalLine::class, 'source');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
