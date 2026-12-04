<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models;

use App\Fundraising\Entities\Models\Factories\SupporterFactory;
use App\Fundraising\Entities\SupporterKind;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Membership\Entities\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A business or person who supports the association with sponsorships or
 * donations. A person may also be a member; linking the two shows their batch
 * publicly and their giving on their own My membership page.
 *
 * @property string $id
 * @property string $name
 * @property SupporterKind $kind
 * @property ?string $member_id
 * @property ?string $public_note
 * @property bool $show_publicly
 */
class Supporter extends Model
{
    /** @use HasFactory<SupporterFactory> */
    use HasFactory, HasUlids, LogsActivity;

    private const OPTIONAL = ['contact_name', 'phone', 'email', 'public_note', 'notes'];

    protected $guarded = [];

    protected $attributes = ['show_publicly' => true];

    protected function casts(): array
    {
        return ['kind' => SupporterKind::class, 'show_publicly' => 'boolean'];
    }

    protected static function newFactory(): SupporterFactory
    {
        return SupporterFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (self $supporter): void {
            $supporter->name = trim((string) preg_replace('/\s+/', ' ', (string) $supporter->name));
            if ($supporter->name === '') {
                throw FundraisingException::supporterNeedsName();
            }
            foreach (self::OPTIONAL as $field) {
                $value = $supporter->getAttribute($field);
                $supporter->setAttribute($field, $value === null || trim((string) $value) === '' ? null : trim((string) $value));
            }
            $supporter->email = $supporter->email ? mb_strtolower($supporter->email) : null;
            if ($supporter->member_id !== null && $supporter->kind !== SupporterKind::Individual) {
                throw FundraisingException::onlyIndividualsLink();
            }
        });
    }

    /**
     * Opens an account. Given a member, the account is theirs: an individual,
     * named after the member unless another name is typed.
     *
     * @param  array{contact_name?: ?string, phone?: ?string, email?: ?string, public_note?: ?string, notes?: ?string, show_publicly?: bool}  $details
     */
    public static function open(?string $name, SupporterKind $kind, array $details = [], ?Member $member = null): self
    {
        $supporter = new self([...$details, 'name' => trim((string) $name) !== '' ? $name : $member?->full_name, 'kind' => $kind]);
        if ($member) {
            $supporter->linkTo($member);
        }

        return $supporter;
    }

    /**
     * A business cannot stay linked to a member.
     *
     * @param  array{contact_name?: ?string, phone?: ?string, email?: ?string, public_note?: ?string, notes?: ?string, show_publicly?: bool}  $details
     */
    public function changeDetails(string $name, SupporterKind $kind, array $details): void
    {
        $this->fill([...$details, 'name' => $name, 'kind' => $kind]);
        if ($kind !== SupporterKind::Individual) {
            $this->member_id = null;
        }
    }

    /** Links the account to a member (making it an individual), or unlinks it. */
    public function linkTo(?Member $member): void
    {
        $this->member_id = $member?->id;
        if ($member) {
            $this->kind = SupporterKind::Individual;
        }
    }

    /** "A/L 2017" for a linked member, otherwise the public note typed by the treasurer. */
    public function noteShown(): ?string
    {
        return $this->member?->batch_key ? "A/L {$this->member->batch_key}" : $this->public_note;
    }

    /** The profile photo of the member's own login, when there is one. */
    public function avatar(): ?string
    {
        return $this->member?->user?->avatar;
    }

    /** Names are compared without case: "lanka hardware" is "Lanka Hardware". */
    public function scopeNamed(Builder $query, string $name): void
    {
        $query->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $name)))]);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
