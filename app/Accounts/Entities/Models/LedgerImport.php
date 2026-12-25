<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One bringing-in of the spreadsheet: the mapping file it came from, how
 * many entries it made, and the reviewer's sign-off.
 *
 * @property string $id
 * @property string $file_name
 * @property string $file_hash
 * @property int $entry_count
 * @property CarbonImmutable $first_date
 * @property CarbonImmutable $last_date
 * @property ?int $imported_by
 * @property ?CarbonImmutable $signed_off_at
 * @property ?int $signed_off_by
 * @property CarbonImmutable $created_at
 * @property-read ?User $importer
 * @property-read ?User $signer
 */
class LedgerImport extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entry_count' => 'integer',
            'first_date' => 'immutable_date',
            'last_date' => 'immutable_date',
            'signed_off_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('An import is kept, never deleted: reverse its entries instead.'));
    }

    public function isSignedOff(): bool
    {
        return $this->signed_off_at !== null;
    }

    /** @return HasMany<JournalEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'import_id');
    }

    /** @return BelongsTo<User, $this> */
    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['file_name', 'entry_count', 'signed_off_at', 'signed_off_by'])->logOnlyDirty();
    }
}
