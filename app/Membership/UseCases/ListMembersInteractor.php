<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\ListMembersRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The member list, paged on the server. Super admins and the membership
 * secretary see everyone; batch representatives only their own batch,
 * whatever batch they ask for. The NIC is never part of it.
 */
final readonly class ListMembersInteractor
{
    private const COLUMNS = ['id', 'full_name', 'membership_number', 'email', 'phone', 'batch_key', 'country', 'category', 'status', 'source', 'applied_at'];

    public function __construct(private BatchAccess $access) {}

    /** @return array{members: array<string, mixed>, options: array{batches: list<int>, countries: list<string>}, lockedBatch: ?int} */
    public function execute(User $user, ListMembersRequest $request): array
    {
        if (! $this->access->canReviewApplicants($user)) {
            throw MembershipException::cannotViewMembers();
        }

        $lockedBatch = $this->access->batchShownTo($user);
        if (! $this->access->seesAllBatches($user) && $lockedBatch === null) {
            throw MembershipException::notLinkedToABatch();
        }

        $query = clone $request;
        if ($lockedBatch !== null) {
            $query->batch = $lockedBatch;
        }

        return [
            'members' => $this->page($query),
            'options' => $this->filterOptions($lockedBatch),
            'lockedBatch' => $lockedBatch,
        ];
    }

    /** @return array<string, mixed> */
    private function page(ListMembersRequest $q): array
    {
        $paginator = $this->filtered($q)
            ->tap(fn (Builder $b) => $this->sort($b, $q->sort, $q->direction))
            ->select(array_map(fn (string $c) => "members.{$c}", self::COLUMNS))
            // Profile photo of the linked login, if the member has signed up and uploaded one.
            ->addSelect(['avatar_path' => DB::table('users')->select('avatar_path')->whereColumn('users.id', 'members.user_id')])
            ->paginate($q->perPage, ['*'], 'page', $q->page);

        return [
            'data' => $paginator->getCollection()->map(fn (Member $m) => [
                'id' => $m->id,
                'name' => $m->full_name,
                'avatar' => $m->avatar_path ? Storage::disk('public')->url($m->avatar_path) : null,
                'number' => $m->membership_number,
                'email' => $m->email,
                'phone' => $m->phone,
                'batch' => $m->batch_key,
                'country' => $m->country,
                'category' => $m->category->value,
                'status' => $m->status->value,
                'source' => $m->source,
                'joined_on' => $m->applied_at?->format('Y-m-d'),
            ])->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }

    /** @return array{batches: list<int>, countries: list<string>} */
    private function filterOptions(?int $batch): array
    {
        $base = fn () => Member::query()->when($batch !== null, fn ($b) => $b->where('batch_key', $batch));

        return [
            'batches' => $base()->whereNotNull('batch_key')->distinct()->orderByDesc('batch_key')->pluck('batch_key')->map(fn ($v) => (int) $v)->all(),
            'countries' => $base()->whereNotNull('country')->where('country', '!=', '')->distinct()->orderBy('country')->pluck('country')->all(),
        ];
    }

    /** @return Builder<Member> */
    private function filtered(ListMembersRequest $q): Builder
    {
        $search = trim((string) $q->search);

        return Member::query()
            ->when($q->status, fn ($b, $v) => $b->where('status', $v))
            ->when($q->category, fn ($b, $v) => $b->where('category', $v))
            ->when($q->batch, fn ($b, $v) => $b->where('batch_key', $v))
            ->when($q->source, fn ($b, $v) => $b->where('source', $v))
            ->when($q->country, fn ($b, $v) => $b->where('country', $v))
            ->when($search !== '', function (Builder $b) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $digits = preg_replace('/\D/', '', $search);
                $b->where(function (Builder $w) use ($like, $digits, $search) {
                    $w->where('full_name', 'like', $like)
                        ->orWhere('membership_number', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                    // "120" or "m120" finds M-120.
                    if ($digits !== '' && preg_match('/^\s*m?\s*-?\s*\d+\s*$/i', $search)) {
                        $w->orWhere('membership_number', 'like', '%-'.$digits);
                    }
                });
            });
    }

    /** @param  Builder<Member>  $b */
    private function sort(Builder $b, string $sort, string $direction): void
    {
        $dir = $direction === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            'name' => $b->orderBy('full_name', $dir),
            // Members without a number or batch always go last; "M-99" sorts before "M-100".
            'batch' => $b->orderByRaw('batch_key is null')->orderBy('batch_key', $dir)->orderBy('full_name'),
            'joined' => $b->orderBy('applied_at', $dir)->orderBy('full_name'),
            default => $b->orderByRaw('membership_number is null')
                ->orderByRaw("length(membership_number) {$dir}")
                ->orderBy('membership_number', $dir)
                ->orderBy('full_name'),
        };

        $b->orderBy('id');
    }
}
