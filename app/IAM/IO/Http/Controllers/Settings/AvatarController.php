<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Settings;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\ChangeProfilePhotoInteractor;
use App\IAM\UseCases\RemoveProfilePhotoInteractor;
use App\IAM\UseCases\Requests\ChangeProfilePhotoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The profile photo shown in the menu and, for office bearers, on admin pages. */
class AvatarController extends Controller
{
    public function update(Request $request, ChangeProfilePhotoInteractor $changePhoto): RedirectResponse
    {
        $changePhoto->execute($request->user(), ChangeProfilePhotoRequest::validateAndCreate($request->all()));

        return to_route('profile.edit');
    }

    public function destroy(Request $request, RemoveProfilePhotoInteractor $removePhoto): RedirectResponse
    {
        $removePhoto->execute($request->user());

        return to_route('profile.edit');
    }
}
