<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models;

use App\Fundraising\UseCases\Exceptions\FundraisingException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something the association raises money for: an event, a tournament, a project drive.
 *
 * @property string $id
 * @property string $name
 * @property ?CarbonImmutable $held_on
 */
class FundraisingEvent extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['held_on' => 'immutable_date'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $event): void {
            $event->name = trim((string) preg_replace('/\s+/', ' ', (string) $event->name));
            if ($event->name === '') {
                throw FundraisingException::eventNeedsName();
            }
        });
    }

    /** The event with this name (case ignored), or a new one, saved. */
    public static function called(string $name): self
    {
        return self::query()->named($name)->first() ?? self::query()->create(['name' => $name]);
    }

    public function scopeNamed(Builder $query, string $name): void
    {
        $query->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $name)))]);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class, 'event_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(SponsorshipPackage::class);
    }

    public function pledges(): HasMany
    {
        return $this->hasMany(SponsorshipPledge::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
