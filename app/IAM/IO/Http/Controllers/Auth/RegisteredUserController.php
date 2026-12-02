<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Auth;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\RegisterAccountInteractor;
use App\IAM\UseCases\Requests\RegisterAccountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/register');
    }

    /** A new account goes straight to "My membership", to apply or find their record. */
    public function store(Request $request, RegisterAccountInteractor $register): RedirectResponse
    {
        $user = $register->execute(RegisterAccountRequest::validateAndCreate($request->all()));

        Auth::login($user);

        return to_route('my-membership');
    }
}
