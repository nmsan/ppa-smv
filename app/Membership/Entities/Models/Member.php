<?php

declare(strict_types=1);

namespace App\Membership\Entities\Models;

use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Batch;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Factories\MemberFactory;
use App\Membership\UseCases\Exceptions\MembershipException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A past pupil on the association's register: an applicant, a member, or
 * someone carried over from the old Google Sheet. A login (User) is linked
 * when they apply online or claim their record.
 *
 * applied → approved → active → expiring → lapsed, or applied → rejected
 * (see MembershipStatus). Rules that must hold however a record is written
 * are kept here: the NIC is stored encrypted with a hash for look-ups, and
 * the batch key follows the O/L and A/L years.
 *
 * @property string $id
 * @property ?int $user_id
 * @property ?string $membership_number
 * @property string $full_name
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $nic
 * @property ?int $ol_year
 * @property ?int $al_year
 * @property ?int $batch_key
 * @property string $source application | register | secretary
 * @property MembershipCategory $category
 * @property MembershipStatus $status
 * @property ?int $fee_cents
 * @property CarbonImmutable $applied_at
 * @property ?CarbonImmutable $approved_at
 * @property ?int $approved_by
 */
class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory, HasUlids, LogsActivity;

    public const FROM_APPLICATION = 'application';

    public const FROM_REGISTER = 'register';

    public const FROM_SECRETARY = 'secretary';

    protected $table = 'members';

    protected $guarded = [];

    protected $hidden = ['nic', 'nic_hash'];

    protected static function newFactory(): MemberFactory
    {
        return MemberFactory::new();
    }

    protected function casts(): array
    {
        return [
            'nic' => 'encrypted',
            'ol_year' => 'integer',
            'al_year' => 'integer',
            'batch_key' => 'integer',
            'fee_cents' => 'integer',
            'category' => MembershipCategory::class,
            'status' => MembershipStatus::class,
            'applied_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $member): void {
            $name = trim((string) preg_replace('/\s+/', ' ', (string) $member->full_name));
            if ($name === '') {
                throw MembershipException::nameRequired();
            }
            $member->full_name = $name;
            $member->email = self::blank($member->email) ? null : strtolower(trim((string) $member->email));

            if ($member->isDirty('nic') || $member->nic_hash === null) {
                $member->nic = self::normaliseNic($member->nic);
                $member->nic_hash = $member->nic === null ? null : self::nicHash($member->nic);
            }

            if ($member->isDirty(['ol_year', 'al_year'])) {
                $member->batch_key = $member->batch()?->key();
            }
        });
    }

    /** Every change to a member record is kept in the activity log, except the NIC itself. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('members')->logAll()->logExcept(['nic', 'nic_hash', 'updated_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    // ── Joining ──────────────────────────────────────────────────────────

    /** A request to join on a plan. The fee at this moment is kept, so later price changes do not affect it. */
    public static function applyFor(User $user, string $fullName, string $email, string $phone, string $nic, Batch $batch, MembershipPlan $plan): self
    {
        if (! $plan->active) {
            throw MembershipException::planClosed($plan->name);
        }

        return new self([
            'user_id' => $user->id,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => trim($phone),
            'nic' => $nic,
            ...self::batchColumns($batch),
            'category' => $plan->category,
            'fee_cents' => $plan->fee_cents,
            'status' => MembershipStatus::Applied,
            'source' => self::FROM_APPLICATION,
            'applied_at' => now(),
        ]);
    }

    /**
     * A person carried over from the old Google Sheet register. With a
     * membership number they start approved (not active: no fee has been paid
     * through the platform yet). Without one they wait as an applicant.
     *
     * @param  array{gender?: ?string, whatsapp?: ?string, country?: ?string, admission_number?: ?string, joined_via?: ?string, fee_2024?: ?string}  $profile
     */
    public static function fromRegister(
        ?MembershipNumber $number,
        MembershipCategory $category,
        string $fullName,
        ?string $email,
        ?string $phone,
        ?string $nic,
        ?Batch $batch,
        array $profile,
        \DateTimeInterface $registeredAt,
    ): self {
        return new self([
            'membership_number' => $number?->value,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'nic' => $nic,
            ...self::batchColumns($batch),
            ...$profile,
            'category' => $category,
            'status' => $number ? MembershipStatus::Approved : MembershipStatus::Applied,
            'source' => self::FROM_REGISTER,
            'applied_at' => $registeredAt,
        ]);
    }

    /**
     * The membership secretary enters someone directly, for example a past
     * pupil who joined at a meeting and does not use the website. With a
     * membership number they start approved and owe the plan's fee; without
     * one they wait in the applicants queue like an online request. The
     * person can later link the record to an account with "Find my record".
     *
     * @param  array{full_name: string, email: ?string, phone: ?string, whatsapp: ?string, nic: ?string, country: ?string, gender: ?string, admission_number: ?string}  $details
     */
    public static function addedBySecretary(array $details, Batch $batch, MembershipCategory $category, ?Money $fee, ?MembershipNumber $number, User $by): self
    {
        return new self([
            ...self::tidy($details),
            ...self::batchColumns($batch),
            'category' => $category,
            'fee_cents' => $fee?->cents,
            'membership_number' => $number?->value,
            'status' => $number ? MembershipStatus::Approved : MembershipStatus::Applied,
            'approved_at' => $number ? now() : null,
            'approved_by' => $number ? $by->id : null,
            'source' => self::FROM_SECRETARY,
            'applied_at' => now(),
        ]);
    }

    /**
     * The next membership number, after the highest one issued, so members
     * imported from the old register keep theirs. Call inside a transaction:
     * the numbers are locked until it ends.
     */
    public static function nextNumber(): MembershipNumber
    {
        $highest = self::query()
            ->whereNotNull('membership_number')
            ->lockForUpdate()
            ->pluck('membership_number')
            ->map(fn (string $n) => MembershipNumber::fromString($n)->sequence())
            ->max() ?? 0;

        return MembershipNumber::fromSequence($highest + 1);
    }

    // ── Moving through the stages ────────────────────────────────────────

    /**
     * The committee accepts the request. They may approve it on another plan
     * (for example annual instead of life, under constitution clause 4.3.1);
     * the fee then follows that plan.
     */
    public function approve(MembershipNumber $number, User $approver, ?MembershipPlan $as = null): void
    {
        $this->moveTo(MembershipStatus::Approved);

        if ($as !== null && $as->category !== $this->category) {
            $this->category = $as->category;
            $this->fee_cents = $as->fee_cents;
        }

        $this->membership_number = $number->value;
        $this->approved_at = now();
        $this->approved_by = $approver->id;
    }

    /** The fee has been collected and recorded by the treasurer: the membership starts. */
    public function activate(): void
    {
        if ($this->status === MembershipStatus::Applied) {
            throw MembershipException::notApprovedYet();
        }

        $this->moveTo(MembershipStatus::Active);
    }

    public function reject(string $reason): void
    {
        if (trim($reason) === '') {
            throw MembershipException::rejectionReasonRequired();
        }

        $this->moveTo(MembershipStatus::Rejected);
        $this->rejection_reason = trim($reason);
    }

    // ── Keeping details up to date ───────────────────────────────────────

    /**
     * The person's own update. While waiting for approval everything can be
     * corrected. After approval the name, NIC and batch are locked: the batch
     * decides who approves and the NIC identifies the person, so only the
     * secretary changes those.
     */
    public function changeOwnDetails(string $fullName, ?string $email, ?string $phone, ?string $whatsapp, ?string $nic, ?Batch $batch, ?string $country): void
    {
        $nic = self::normaliseNic($nic);

        if ($this->isLocked()) {
            $name = trim((string) preg_replace('/\s+/', ' ', $fullName));
            $sameBatch = $this->ol_year === $batch?->olYear && $this->al_year === $batch?->alYear;

            if ($name !== $this->full_name || $nic !== $this->nic || ! $sameBatch) {
                throw MembershipException::lockedDetails();
            }
        }

        $this->fill([
            ...self::tidy(['full_name' => $fullName, 'email' => $email, 'phone' => $phone, 'whatsapp' => $whatsapp, 'nic' => $nic, 'country' => $country]),
            ...self::batchColumns($batch),
        ]);
    }

    /**
     * The membership secretary corrects a record. Unlike the person's own
     * update nothing is locked: name, NIC, batch and plan can all change.
     * Changing the plan also sets the fee to that plan's ($fee), or none for honorary.
     *
     * @param  array{full_name: string, email: ?string, phone: ?string, whatsapp: ?string, nic: ?string, country: ?string, gender: ?string, admission_number: ?string}  $details
     */
    public function correctBySecretary(array $details, ?Batch $batch, MembershipCategory $category, ?Money $fee): void
    {
        $this->fill([...self::tidy($details), ...self::batchColumns($batch)]);

        if ($category !== $this->category) {
            $this->category = $category;
            $this->fee_cents = $fee?->cents;
        }
    }

    /** Links a record from the old register to the account of the person it belongs to. */
    public function linkToAccount(User $user): void
    {
        if ($this->user_id !== null) {
            throw MembershipException::recordAlreadyLinked();
        }

        $this->user_id = $user->id;
        $this->email ??= $user->email;
    }

    /** Whether the phone number or NIC given matches this record, to prove a claim. */
    public function matchesClaim(?string $phone, ?string $nic): bool
    {
        $digits = fn (?string $v) => $v === null ? '' : ltrim((string) preg_replace('/\D/', '', $v), '0');

        $phoneMatches = $phone !== null && $this->phone !== null && strlen($digits($phone)) >= 9
            && (str_ends_with($digits($this->phone), $digits($phone)) || str_ends_with($digits($phone), $digits($this->phone)));
        $nicMatches = $nic !== null && $this->nic !== null && self::normaliseNic($nic) === $this->nic;

        return $phoneMatches || $nicMatches;
    }

    // ── Reading ──────────────────────────────────────────────────────────

    public function batch(): ?Batch
    {
        return $this->ol_year || $this->al_year ? Batch::of($this->ol_year, $this->al_year) : null;
    }

    public function number(): ?MembershipNumber
    {
        return $this->membership_number ? MembershipNumber::fromString($this->membership_number) : null;
    }

    /** The fee agreed when the request was made (or when approved on another plan). Null for old register records. */
    public function fee(): ?Money
    {
        return $this->fee_cents === null ? null : Money::fromCents($this->fee_cents);
    }

    /** After approval the name, NIC and batch can only be changed by the secretary. */
    public function isLocked(): bool
    {
        return $this->status !== MembershipStatus::Applied;
    }

    public function isMember(): bool
    {
        return in_array($this->status, MembershipStatus::members(), true);
    }

    /** Members in good standing: approved, active or expiring. */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereIn('status', MembershipStatus::members());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MembershipPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeWithNic(Builder $query, string $nic): void
    {
        $query->where('nic_hash', self::nicHash((string) self::normaliseNic($nic)));
    }

    /** @param  Builder<self>  $query */
    public function scopeApplicants(Builder $query): void
    {
        $query->where('status', MembershipStatus::Applied);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** NICs are looked up by this keyed hash; the NIC itself is stored encrypted. */
    public static function nicHash(string $nic): string
    {
        return hash_hmac('sha256', strtoupper(trim($nic)), (string) config('app.key'));
    }

    public static function normaliseNic(?string $nic): ?string
    {
        return self::blank($nic) ? null : strtoupper((string) preg_replace('/\s+/', '', (string) $nic));
    }

    private function moveTo(MembershipStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw MembershipException::cannotMove($this->status->value, $next->value);
        }

        $this->status = $next;
    }

    /** @return array{ol_year: ?int, al_year: ?int} */
    private static function batchColumns(?Batch $batch): array
    {
        return ['ol_year' => $batch?->olYear, 'al_year' => $batch?->alYear];
    }

    /**
     * @param  array<string, ?string>  $details
     * @return array<string, ?string>
     */
    private static function tidy(array $details): array
    {
        return array_map(fn (?string $value) => self::blank($value) ? null : trim((string) $value), $details);
    }

    private static function blank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
