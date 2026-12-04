<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Auth;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\ConfirmPasswordInteractor;
use App\IAM\UseCases\Requests\ConfirmPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConfirmablePasswordController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('auth/confirm-password');
    }

    public function store(Request $request, ConfirmPasswordInteractor $confirm): RedirectResponse
    {
        $confirm->execute($request->user(), ConfirmPasswordRequest::validateAndCreate($request->all()));

        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
