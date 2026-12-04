<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\AppointEventAdminsRequest;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Sets who looks after an event. Being appointed gives the event-admin role,
 * which opens the admin portal; losing the last event takes it away again.
 */
final readonly class AppointEventAdminsInteractor
{
    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, AppointEventAdminsRequest $request): Event
    {
        if (! $this->access->canCreateEvents($user)) {
            throw EventsException::onlyTreasurer();
        }

        return DB::transaction(function () use ($eventId, $request): Event {
            $event = Event::query()->find($eventId) ?? throw EventsException::eventNotFound();

            $admins = [];
            foreach ($request->emails as $email) {
                $admins[] = User::query()->whereRaw('lower(email) = ?', [$email])->first()
                    ?? throw EventsException::noLoginWithEmail($email);
            }

            $before = $event->admins()->pluck('users.id')->all();
            $event->admins()->sync(array_map(fn (User $u) => $u->id, $admins));

            RoleModel::findOrCreate(Role::EventAdmin->value, 'web');
            foreach ($admins as $admin) {
                $admin->assignRole(Role::EventAdmin->value);
            }
            $removed = User::query()->whereKey(array_diff($before, array_map(fn (User $u) => $u->id, $admins)))->get();
            foreach ($removed as $former) {
                if (! DB::table('event_admins')->where('user_id', $former->id)->exists()) {
                    $former->removeRole(Role::EventAdmin->value);
                }
            }

            return $event;
        });
    }
}
