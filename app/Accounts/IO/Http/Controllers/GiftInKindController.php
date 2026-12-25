<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\GetGiftsInKindInteractor;
use App\Accounts\UseCases\RecordGiftInKindInteractor;
use App\Accounts\UseCases\Requests\GiftInKindRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Gifts given instead of money. Each action calls one interactor. */
class GiftInKindController extends Controller
{
    public function index(Request $request, GetGiftsInKindInteractor $get): Response
    {
        return Inertia::render('admin/accounts/gifts-in-kind', $get->execute($request->user()));
    }

    public function store(Request $request, RecordGiftInKindInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), GiftInKindRequest::validateAndCreate($request->all()));

        return back()->with('success', "Gift in kind {$entry->number} recorded.");
    }
}
