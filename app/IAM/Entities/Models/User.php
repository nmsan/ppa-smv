<?php

declare(strict_types=1);

namespace App\IAM\Entities\Models;

use App\IAM\Entities\Models\Factories\UserFactory;
use App\IAM\Entities\Role;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

/**
 * A login. Being a member is separate (App\Membership\Entities\Models\Member):
 * anyone can sign up, and a login is linked to a membership when they apply
 * or claim their record from the old register.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'avatar_path',
    ];

    /**
     * Computed attributes included when the user is serialized (e.g. shared with Inertia).
     *
     * @var list<string>
     */
    protected $appends = [
        'avatar',
    ];

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function holds(Role ...$roles): bool
    {
        return $this->hasAnyRole(array_map(fn (Role $role) => $role->value, $roles));
    }

    /** Office bearers work in the admin portal; everyone else uses "My membership". */
    public function worksInAdminPortal(): bool
    {
        return $this->holds(...Role::adminPortal());
    }

    /** Public URL of the profile photo, or null when none is uploaded. */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn () => $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null);
    }
}
