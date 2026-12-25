<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\EnterStatementLineInteractor;
use App\Accounts\UseCases\GetBankInteractor;
use App\Accounts\UseCases\ImportBankStatementInteractor;
use App\Accounts\UseCases\MarkInOpeningBalanceInteractor;
use App\Accounts\UseCases\MatchBankLinesInteractor;
use App\Accounts\UseCases\Periods;
use App\Accounts\UseCases\PrepareReconciliationInteractor;
use App\Accounts\UseCases\Requests\MatchRequest;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\Accounts\UseCases\Requests\ReconciliationRequest;
use App\Accounts\UseCases\Requests\StatementEntryRequest;
use App\Accounts\UseCases\Requests\StatementUploadRequest;
use App\Accounts\UseCases\SignOffReconciliationInteractor;
use App\Accounts\UseCases\UnmatchBankLinesInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A bank account against its statement: upload, match, reconcile. Each action calls one interactor. */
class BankController extends Controller
{
    public function show(Request $request, string $account, GetBankInteractor $get): Response
    {
        return Inertia::render('admin/accounts/bank', $get->execute($request->user(), $account, MonthRequest::validateAndCreate($request->query())));
    }

    public function upload(Request $request, string $account, ImportBankStatementInteractor $import): RedirectResponse
    {
        $result = $import->execute($request->user(), $account, StatementUploadRequest::validateAndCreate($request->all()));
        $s = $result['statement'];
        $message = "Statement read: {$s->lines_added} new ".($s->lines_added === 1 ? 'line' : 'lines');
        if ($s->lines_already_in > 0) {
            $message .= ", {$s->lines_already_in} already in";
        }
        if ($s->lines_before_books > 0) {
            $message .= ", {$s->lines_before_books} from before the books started left out";
        }

        return back()->with('success', $message.". {$result['matched']} matched on their own.");
    }

    public function match(Request $request, string $account, MatchBankLinesInteractor $match): RedirectResponse
    {
        $match->execute($request->user(), $account, MatchRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Matched.');
    }

    public function inOpening(Request $request, string $account, MarkInOpeningBalanceInteractor $mark): RedirectResponse
    {
        $mark->execute($request->user(), $account, MatchRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Marked as already in the opening balance.');
    }

    public function unmatch(Request $request, string $match, UnmatchBankLinesInteractor $unmatch): RedirectResponse
    {
        $unmatch->execute($request->user(), $match);

        return back()->with('success', 'Match undone.');
    }

    public function enterLine(Request $request, string $line, EnterStatementLineInteractor $enter): RedirectResponse
    {
        $entry = $enter->execute($request->user(), $line, StatementEntryRequest::validateAndCreate($request->all()));

        return back()->with('success', "Entered as {$entry->number} and matched.");
    }

    public function reconcile(Request $request, string $account, string $month, PrepareReconciliationInteractor $prepare): RedirectResponse
    {
        $start = Periods::parse($month) ?? abort(404);
        $prepare->execute($request->user(), $account, $start, ReconciliationRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Reconciliation for '.Periods::label($start).' prepared. It goes to the finance reviewer to sign off.');
    }

    public function signOffReconciliation(Request $request, string $reconciliation, SignOffReconciliationInteractor $signOff): RedirectResponse
    {
        $signed = $signOff->execute($request->user(), $reconciliation);

        return back()->with('success', 'Reconciliation for '.Periods::label($signed->month).' signed off.');
    }
}
