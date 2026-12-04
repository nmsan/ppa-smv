<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Auth;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\Requests\SignInRequest;
use App\IAM\UseCases\SignInInteractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request, SignInInteractor $signIn): RedirectResponse
    {
        $user = $signIn->execute(SignInRequest::validateAndCreate([...$request->all(), 'ip' => (string) $request->ip()]));

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
