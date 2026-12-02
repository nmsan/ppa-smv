<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Settings;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\ChangePasswordInteractor;
use App\IAM\UseCases\Requests\ChangePasswordRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/password', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request, ChangePasswordInteractor $changePassword): RedirectResponse
    {
        $changePassword->execute($request->user(), ChangePasswordRequest::validateAndCreate($request->all()));

        return back();
    }
}
