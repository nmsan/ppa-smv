<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\Entities\EntryKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One receipt, payment, transfer or journal in the books, with its number
 * and its lines. Once saved it never changes and is never deleted: a mistake
 * is corrected by a reversal, a new entry that cancels it, so the history
 * stays. Only a sign-off may be added afterwards.
 *
 * @property string $id
 * @property string $number
 * @property EntryKind $kind
 * @property CarbonImmutable $entered_on
 * @property string $description
 * @property ?string $counterparty
 * @property ?string $reference
 * @property ?string $cheque_number
 * @property ?string $paper_receipt_number
 * @property ?string $evidence_path
 * @property ?string $no_evidence_reason
 * @property ?string $reverses_id
 * @property ?string $import_id
 * @property ?int $entered_by
 * @property ?CarbonImmutable $signed_off_at
 * @property ?int $signed_off_by
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, JournalLine> $lines
 * @property-read ?JournalEntry $reverses
 * @property-read ?JournalEntry $reversal
 * @property-read ?User $enteredBy
 * @property-read ?User $signedOffBy
 */
class JournalEntry extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    private const AFTER_SAVING = ['signed_off_at', 'signed_off_by', 'updated_at'];

    protected function casts(): array
    {
        return [
            'kind' => EntryKind::class,
            'entered_on' => 'immutable_date',
            'signed_off_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $entry): void {
            $entry->description = trim((string) preg_replace('/\s+/', ' ', (string) $entry->description));
            foreach (['counterparty', 'reference', 'cheque_number', 'paper_receipt_number', 'no_evidence_reason'] as $field) {
                $value = $entry->{$field} === null ? null : trim((string) $entry->{$field});
                $entry->{$field} = $value === '' ? null : $value;
            }
        });

        static::updating(function (self $entry): void {
            if (array_diff(array_keys($entry->getDirty()), self::AFTER_SAVING) !== []) {
                throw AccountsException::entryIsFixed();
            }
        });

        static::deleting(fn () => throw AccountsException::entryIsFixed());
    }

    public function isReversed(): bool
    {
        return $this->reversal()->exists();
    }

    public function isSignedOff(): bool
    {
        return $this->signed_off_at !== null;
    }

    public function signOff(User $by, DateTimeInterface $now): void
    {
        if ($this->isSignedOff()) {
            throw AccountsException::alreadySignedOff();
        }
        if ($this->entered_by === $by->id) {
            throw AccountsException::cannotSignOwnEntry();
        }
        $this->signed_off_at = CarbonImmutable::instance($now);
        $this->signed_off_by = $by->id;
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('position');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** @return HasOne<JournalEntry, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function signedOffBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
