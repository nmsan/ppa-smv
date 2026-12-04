<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\IAM\UseCases\Concerns\ManagesOffices;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role as RoleModel;

/** The Roles page: each office with the people who hold it, and accounts matching a search to add. */
final readonly class ListRolesInteractor
{
    use ManagesOffices;

    /**
     * @return array{
     *     roles: list<array{name: string, label: string, appointedElsewhere: ?string, holders: list<array{id: int, name: string, email: string}>}>,
     *     accounts: list<array{id: int, name: string, email: string}>,
     *     search: string,
     * }
     */
    public function execute(User $user, ?string $search): array
    {
        $this->authorise($user);

        $roles = RoleModel::query()
            ->where('guard_name', 'web')
            ->whereNotIn('name', Role::hiddenFromRolesPage())
            ->orderBy('name')
            ->get()
            ->map(fn (RoleModel $role) => [
                'name' => $role->name,
                'label' => self::label($role->name),
                'appointedElsewhere' => Role::appointedElsewhere($role->name),
                'holders' => $this->people(User::role($role->name)->orderBy('name')),
            ])
            ->values()
            ->all();

        $search = trim((string) $search);

        return [
            'roles' => $roles,
            'accounts' => mb_strlen($search) < 2 ? [] : $this->people($this->matching($search)->orderBy('name')->limit(10)),
            'search' => $search,
        ];
    }

    private function matching(string $search): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';

        return User::query()->where(fn ($q) => $q
            ->whereRaw('lower(name) like ?', [$like])
            ->orWhereRaw('lower(email) like ?', [$like]));
    }

    /** @return list<array{id: int, name: string, email: string}> */
    private function people(Builder $query): array
    {
        return $query->get(['id', 'name', 'email'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])
            ->all();
    }
}
