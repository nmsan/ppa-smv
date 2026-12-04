<?php

declare(strict_types=1);

namespace App\IAM\IO\Http\Controllers\Auth;

use App\Foundation\IO\Http\Controllers\Controller;
use App\IAM\UseCases\Requests\SendPasswordResetLinkRequest;
use App\IAM\UseCases\SendPasswordResetLinkInteractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request, SendPasswordResetLinkInteractor $sendLink): RedirectResponse
    {
        $sendLink->execute(SendPasswordResetLinkRequest::validateAndCreate($request->all()));

        return back()->with('status', __('A reset link will be sent if the account exists.'));
    }
}
