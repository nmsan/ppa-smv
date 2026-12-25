<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\DownloadEntryEvidenceInteractor;
use App\Accounts\UseCases\ExportCashBookPdfInteractor;
use App\Accounts\UseCases\ExportReceiptPdfInteractor;
use App\Accounts\UseCases\GetAccountsOverviewInteractor;
use App\Accounts\UseCases\GetCashBookInteractor;
use App\Accounts\UseCases\GetJournalEntryInteractor;
use App\Accounts\UseCases\GetTrialBalanceInteractor;
use App\Accounts\UseCases\RecordAdjustmentInteractor;
use App\Accounts\UseCases\RecordFundTransferInteractor;
use App\Accounts\UseCases\RecordPaymentInteractor;
use App\Accounts\UseCases\RecordProviderPayoutInteractor;
use App\Accounts\UseCases\RecordReceiptInteractor;
use App\Accounts\UseCases\RecordTransferInteractor;
use App\Accounts\UseCases\Requests\AdjustmentRequest;
use App\Accounts\UseCases\Requests\FundTransferRequest;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\Accounts\UseCases\Requests\ProviderPayoutRequest;
use App\Accounts\UseCases\Requests\ReceiptRequest;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\Accounts\UseCases\Requests\TransferRequest;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Accounts\UseCases\ReverseJournalEntryInteractor;
use App\Accounts\UseCases\SignOffEntryInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The books: the overview, each account's book, entries, and the forms that post them. Each action calls one interactor. */
class AccountsController extends Controller
{
    public function index(Request $request, GetAccountsOverviewInteractor $get): Response
    {
        return Inertia::render('admin/accounts/index', $get->execute($request->user()));
    }

    public function book(Request $request, string $account, GetCashBookInteractor $get): Response
    {
        return Inertia::render('admin/accounts/book', $get->execute($request->user(), $account, MonthRequest::validateAndCreate($request->all())));
    }

    public function bookPdf(Request $request, string $account, ExportCashBookPdfInteractor $export): HttpResponse
    {
        return self::file($export->execute($request->user(), $account, MonthRequest::validateAndCreate($request->all())));
    }

    public function entry(Request $request, string $entry, GetJournalEntryInteractor $get): Response
    {
        return Inertia::render('admin/accounts/entry', $get->execute($request->user(), $entry));
    }

    public function evidence(Request $request, string $entry, DownloadEntryEvidenceInteractor $download): HttpResponse
    {
        return self::file($download->execute($request->user(), $entry));
    }

    public function receiptPdf(Request $request, string $entry, ExportReceiptPdfInteractor $export): HttpResponse
    {
        return self::file($export->execute($request->user(), $entry));
    }

    public function trialBalance(Request $request, GetTrialBalanceInteractor $get): Response
    {
        return Inertia::render('admin/accounts/trial-balance', $get->execute($request->user(), MonthRequest::validateAndCreate($request->all())));
    }

    public function receive(Request $request, RecordReceiptInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), ReceiptRequest::validateAndCreate($request->all()));

        return back()->with('success', "Receipt {$entry->number} for ".self::amount($entry->lines->where('amount_cents', '>', 0)->sum('amount_cents')).' recorded.');
    }

    public function pay(Request $request, RecordPaymentInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), PaymentRequest::validateAndCreate($request->all()));
        if ($entry instanceof PaymentApproval) {
            return back()->with('success', 'The payment of '.self::amount($entry->amount_cents).' is above the approval limit, so it waits for the finance reviewer before it is entered.');
        }

        return back()->with('success', "Payment {$entry->number} for ".self::amount($entry->lines->where('amount_cents', '>', 0)->sum('amount_cents')).' recorded.');
    }

    public function transfer(Request $request, RecordTransferInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), TransferRequest::validateAndCreate($request->all()));

        return back()->with('success', "Transfer {$entry->number} recorded.");
    }

    public function payout(Request $request, RecordProviderPayoutInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), ProviderPayoutRequest::validateAndCreate($request->all()));

        return back()->with('success', "Payout {$entry->number} recorded.");
    }

    public function fundTransfer(Request $request, RecordFundTransferInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), FundTransferRequest::validateAndCreate($request->all()));

        return back()->with('success', "Fund transfer {$entry->number} recorded.");
    }

    public function adjust(Request $request, RecordAdjustmentInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), AdjustmentRequest::validateAndCreate($request->all()));

        return back()->with('success', "Adjustment {$entry->number} recorded.");
    }

    public function reverse(Request $request, string $entry, ReverseJournalEntryInteractor $reverse): RedirectResponse
    {
        $reversal = $reverse->execute($request->user(), $entry, ReverseEntryRequest::validateAndCreate($request->all()));

        return to_route('admin.accounts.entries.show', $reversal->id)->with('success', "Reversed by {$reversal->number}.");
    }

    public function signOff(Request $request, string $entry, SignOffEntryInteractor $signOff): RedirectResponse
    {
        $signed = $signOff->execute($request->user(), $entry);

        return back()->with('success', "{$signed->number} signed off.");
    }

    public static function file(DownloadFile $file): HttpResponse
    {
        return response($file->contents, 200, [
            'Content-Type' => $file->mimeType,
            'Content-Disposition' => 'inline; filename="'.addcslashes($file->filename, '"\\').'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private static function amount(int|float $cents): string
    {
        return Money::fromCents((int) $cents)->format();
    }
}
