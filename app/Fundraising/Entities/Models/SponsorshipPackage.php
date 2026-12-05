<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models;

use App\Fundraising\UseCases\Exceptions\FundraisingException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A level of sponsorship offered for a fundraising event (Gold, Silver), with
 * its price and what the sponsor gets. A pledge copies the benefits when it
 * is agreed, so changing a package later does not change past promises.
 *
 * @property string $id
 * @property string $fundraising_event_id
 * @property string $name
 * @property int $amount_cents
 * @property list<string> $benefits
 */
class SponsorshipPackage extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'benefits' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $package): void {
            $package->name = trim((string) preg_replace('/\s+/', ' ', (string) $package->name));
            if ($package->name === '') {
                throw FundraisingException::packageNeedsName();
            }
            if ($package->amount_cents <= 0) {
                throw FundraisingException::amountNeeded();
            }
            $package->benefits = array_values(array_filter(array_map(
                fn ($b) => trim((string) preg_replace('/\s+/', ' ', (string) $b)),
                $package->benefits ?? [],
            ), fn (string $b) => $b !== ''));
        });
    }

    /** @return BelongsTo<FundraisingEvent, $this> */
    public function fundraisingEvent(): BelongsTo
    {
        return $this->belongsTo(FundraisingEvent::class);
    }

    /** @return HasMany<SponsorshipPledge, $this> */
    public function pledges(): HasMany
    {
        return $this->hasMany(SponsorshipPledge::class, 'package_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
