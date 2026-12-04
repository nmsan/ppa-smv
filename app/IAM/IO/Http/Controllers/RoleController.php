<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\AssignRoleInteractor;
use App\IAM\UseCases\ListRolesInteractor;
use App\IAM\UseCases\RemoveRoleInteractor;
use App\IAM\UseCases\Requests\AssignRoleRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The super admin's Roles page: who holds each office. Roles themselves come from migrations and seeders. */
class RoleController extends Controller
{
    public function index(Request $request, ListRolesInteractor $list): Response
    {
        return Inertia::render('admin/roles/index', $list->execute($request->user(), $request->string('search')->toString()));
    }

    public function assign(Request $request, string $role, AssignRoleInteractor $assign): RedirectResponse
    {
        [$person, $label] = $assign->execute($request->user(), $role, AssignRoleRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$person->name} is now {$label}.");
    }

    public function remove(Request $request, string $role, string $user, RemoveRoleInteractor $remove): RedirectResponse
    {
        [$person, $label] = $remove->execute($request->user(), $role, $user);

        return back()->with('success', "{$person->name} is no longer {$label}.");
    }
}
