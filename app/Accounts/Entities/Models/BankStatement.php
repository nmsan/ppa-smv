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
 * One upload of the bank's statement. Its lines are kept; uploading an
 * overlapping statement again adds only the lines not already in.
 *
 * @property string $id
 * @property string $ledger_account_id
 * @property string $file_name
 * @property ?CarbonImmutable $first_on
 * @property ?CarbonImmutable $last_on
 * @property int $lines_added
 * @property int $lines_already_in
 * @property int $lines_before_books
 * @property ?int $uploaded_by
 * @property CarbonImmutable $created_at
 * @property-read LedgerAccount $account
 * @property-read ?User $uploader
 */
class BankStatement extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_on' => 'immutable_date',
            'last_on' => 'immutable_date',
            'lines_added' => 'integer',
            'lines_already_in' => 'integer',
            'lines_before_books' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<BankStatementLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['file_name', 'lines_added'])->logOnlyDirty();
    }
}
