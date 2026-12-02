<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Auth;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\Requests\ResetForgottenPasswordRequest;
use App\IAM\UseCases\ResetForgottenPasswordInteractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]);
    }

    public function store(Request $request, ResetForgottenPasswordInteractor $reset): RedirectResponse
    {
        $status = $reset->execute(ResetForgottenPasswordRequest::validateAndCreate($request->all()));

        return to_route('login')->with('status', $status);
    }
}
