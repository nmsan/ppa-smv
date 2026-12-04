<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Settings;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\DeleteAccountInteractor;
use App\IAM\UseCases\Requests\ConfirmPasswordRequest;
use App\IAM\UseCases\Requests\UpdateProfileRequest;
use App\IAM\UseCases\UpdateProfileInteractor;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request, UpdateProfileInteractor $updateProfile): RedirectResponse
    {
        $updateProfile->execute($request->user(), UpdateProfileRequest::validateAndCreate($request->all()));

        return to_route('profile.edit');
    }

    public function destroy(Request $request, DeleteAccountInteractor $deleteAccount): RedirectResponse
    {
        $deleteAccount->execute($request->user(), ConfirmPasswordRequest::validateAndCreate($request->all()));

        // Not logout(): that saves a new remember token, which would write the deleted user back.
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
