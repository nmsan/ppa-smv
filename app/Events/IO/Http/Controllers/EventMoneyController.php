<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AddBudgetLineInteractor;
use App\Events\UseCases\DeleteBudgetLineInteractor;
use App\Events\UseCases\DownloadExpenseReceiptInteractor;
use App\Events\UseCases\GetEventMoneyInteractor;
use App\Events\UseCases\RecordEventExpenseInteractor;
use App\Events\UseCases\Requests\BudgetLineRequest;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\Events\UseCases\Requests\VerifyExpenseRequest;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Events\UseCases\UpdateBudgetLineInteractor;
use App\Events\UseCases\VerifyEventExpenseInteractor;
use App\Events\UseCases\VoidEventExpenseInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** An event's Money tab: budget, expenses and the statement. Each action calls one interactor. */
class EventMoneyController extends Controller
{
    public function index(Request $request, string $event, GetEventMoneyInteractor $get): Response
    {
        return Inertia::render('admin/events/money', $get->execute($request->user(), $event));
    }

    public function addBudgetLine(Request $request, string $event, AddBudgetLineInteractor $add): RedirectResponse
    {
        $add->execute($request->user(), $event, BudgetLineRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Added to the budget.');
    }

    public function updateBudgetLine(Request $request, string $event, string $line, UpdateBudgetLineInteractor $update): RedirectResponse
    {
        $update->execute($request->user(), $event, $line, BudgetLineRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Budget saved.');
    }

    public function deleteBudgetLine(Request $request, string $event, string $line, DeleteBudgetLineInteractor $delete): RedirectResponse
    {
        $delete->execute($request->user(), $event, $line);

        return back()->with('success', 'Taken out of the budget.');
    }

    public function recordExpense(Request $request, string $event, RecordEventExpenseInteractor $record): RedirectResponse
    {
        $expense = $record->execute($request->user(), $event, EventExpenseRequest::validateAndCreate($request->all()));
        $amount = Money::fromCents($expense->amount_cents)->format();

        return back()->with('success', $expense->isVerified()
            ? "{$amount} to {$expense->payee} recorded."
            : "{$amount} to {$expense->payee} recorded. It waits for the treasurer to verify it.");
    }

    public function verifyExpense(Request $request, string $event, string $expense, VerifyEventExpenseInteractor $verify): RedirectResponse
    {
        $verify->execute($request->user(), $event, $expense, VerifyExpenseRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Expense verified.');
    }

    public function voidExpense(Request $request, string $event, string $expense, VoidEventExpenseInteractor $void): RedirectResponse
    {
        $void->execute($request->user(), $event, $expense, VoidExpenseRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Expense voided. It no longer counts.');
    }

    public function receipt(Request $request, string $event, string $expense, DownloadExpenseReceiptInteractor $download): HttpResponse
    {
        return TicketController::file($download->execute($request->user(), $event, $expense));
    }
}
