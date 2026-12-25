<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\AddMoneyAccountInteractor;
use App\Accounts\UseCases\AddRestrictedFundInteractor;
use App\Accounts\UseCases\BackfillPlatformRecordsInteractor;
use App\Accounts\UseCases\GetAccountsSetupInteractor;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\Requests\MoneyAccountRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\RestrictedFundRequest;
use App\Accounts\UseCases\UpdateMoneyAccountInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Setting up the books: money accounts, restricted funds and the opening position. */
class AccountsSetupController extends Controller
{
    public function index(Request $request, GetAccountsSetupInteractor $get): Response
    {
        return Inertia::render('admin/accounts/setup', $get->execute($request->user()));
    }

    public function opening(Request $request, RecordOpeningPositionInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), OpeningPositionRequest::validateAndCreate($request->all()));

        return to_route('admin.accounts.index')->with('success', "Opening position recorded as {$entry->number}. The finance reviewer signs it off next.");
    }

    public function addAccount(Request $request, AddMoneyAccountInteractor $add): RedirectResponse
    {
        $account = $add->execute($request->user(), MoneyAccountRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$account->name} added.");
    }

    public function updateAccount(Request $request, string $account, UpdateMoneyAccountInteractor $update): RedirectResponse
    {
        $saved = $update->execute($request->user(), $account, MoneyAccountRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$saved->name} saved.");
    }

    public function backfill(Request $request, BackfillPlatformRecordsInteractor $backfill): RedirectResponse
    {
        $result = $backfill->execute($request->user());
        $skipped = count($result['skipped']);

        return back()->with('success', "{$result['posted']} records from the rest of the platform entered in To be placed."
            .($skipped > 0 ? " {$skipped} could not be entered; ask the developer to run php artisan accounts:backfill to see why." : ''));
    }

    public function addFund(Request $request, AddRestrictedFundInteractor $add): RedirectResponse
    {
        $fund = $add->execute($request->user(), RestrictedFundRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$fund->name} added.");
    }
}
