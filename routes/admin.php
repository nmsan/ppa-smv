<?php

use App\Accounts\IO\Http\Controllers\AccountsController;
use App\Accounts\IO\Http\Controllers\AccountsSetupController;
use App\Accounts\IO\Http\Controllers\AdvanceController;
use App\Accounts\IO\Http\Controllers\BankController;
use App\Accounts\IO\Http\Controllers\CashCountController;
use App\Accounts\IO\Http\Controllers\EquipmentController;
use App\Accounts\IO\Http\Controllers\EventFundController;
use App\Accounts\IO\Http\Controllers\GiftInKindController;
use App\Accounts\IO\Http\Controllers\ImportController;
use App\Accounts\IO\Http\Controllers\LoanController;
use App\Accounts\IO\Http\Controllers\MonthController;
use App\Accounts\IO\Http\Controllers\MyCashController;
use App\Accounts\IO\Http\Controllers\PaymentApprovalController;
use App\Accounts\IO\Http\Controllers\ReportController;
use App\Accounts\IO\Http\Controllers\YearEndController;
use App\Events\IO\Http\Controllers\EventCommitteeController;
use App\Events\IO\Http\Controllers\EventController;
use App\Events\IO\Http\Controllers\EventDocumentController;
use App\Events\IO\Http\Controllers\EventMoneyController;
use App\Events\IO\Http\Controllers\EventNoticesController;
use App\Events\IO\Http\Controllers\EventReportController;
use App\Events\IO\Http\Controllers\EventRunSheetController;
use App\Events\IO\Http\Controllers\EventSupportController;
use App\Events\IO\Http\Controllers\EventTaskController;
use App\Fundraising\IO\Http\Controllers\SupporterController;
use App\IAM\IO\Http\Controllers\RoleController;
use App\Membership\IO\Http\Controllers\ApplicantController;
use App\Membership\IO\Http\Controllers\MemberController;
use App\Membership\IO\Http\Controllers\MembershipPaymentController;
use App\Membership\IO\Http\Controllers\MembershipPlanController;
use App\Reporting\IO\Http\Controllers\EventsReportController;
use App\Website\IO\Http\Controllers\ContentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:super-admin|membership-secretary|batch-representative'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::post('members', [MemberController::class, 'store'])->name('members.store');
        Route::get('members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::put('members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::get('applicants', [ApplicantController::class, 'index'])->name('applicants.index');
        Route::post('applicants/{member}/approve', [ApplicantController::class, 'approve'])->name('applicants.approve');
    });

Route::middleware(['auth', 'role:super-admin|content-editor'])
    ->prefix('admin/content')
    ->name('admin.content.')
    ->controller(ContentController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('uploads', 'upload')->name('upload');
        Route::get('{type}', 'show')->name('show');
        Route::put('{type}', 'updateSingle')->name('update-single');
        Route::get('{type}/create', 'create')->name('create');
        Route::post('{type}/entries', 'store')->name('store');
        Route::get('{type}/{entry}/edit', 'edit')->name('edit');
        Route::put('{type}/{entry}', 'update')->name('update');
        Route::delete('{type}/{entry}', 'destroy')->name('destroy');
        Route::post('{type}/{entry}/move', 'move')->name('move');
    });

Route::middleware(['auth', 'role:super-admin|treasurer'])
    ->prefix('admin/supporters')
    ->name('admin.supporters.')
    ->controller(SupporterController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('events/{event}', 'renameEvent')->name('events.update');
        Route::post('contributions/{contribution}/void', 'void')->name('contributions.void');
        Route::get('{supporter}', 'show')->name('show');
        Route::put('{supporter}', 'update')->name('update');
        Route::put('{supporter}/member', 'link')->name('link');
        Route::post('{supporter}/contributions', 'contribute')->name('contribute');
    });

Route::middleware(['auth', 'role:super-admin|treasurer'])
    ->prefix('admin/membership')
    ->name('admin.membership.')
    ->group(function () {
        Route::get('plans', [MembershipPlanController::class, 'index'])->name('plans.index');
        Route::put('plans/{category}', [MembershipPlanController::class, 'update'])->name('plans.update');
        Route::get('payments', [MembershipPaymentController::class, 'index'])->name('payments.index');
        Route::post('payments/{member}', [MembershipPaymentController::class, 'store'])->name('payments.store');
    });

// Which events an event admin sees is decided by Events\UseCases\EventAccess, not here.
Route::middleware(['auth', 'role:super-admin|treasurer|event-admin'])
    ->prefix('admin/events')
    ->name('admin.events.')
    ->controller(EventController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('refunds', 'refunds')->name('refunds');
        Route::post('orders/{order}/refunded', 'refunded')->name('orders.refunded');
        Route::post('sales/{sale}/void', 'void')->name('sales.void');
        Route::get('sales/{sale}/tickets.pdf', 'saleTickets')->name('sales.tickets');
        // Each send is a full email with a PDF, to any address given: kept to a few a minute.
        Route::post('sales/{sale}/send', 'sendTickets')->middleware('throttle:10,1')->name('sales.send');
        Route::put('sales/{sale}/names', 'nameGuests')->name('sales.names');
        // An event's workspace: Overview, then one page per tab (docs/design/events-ux.md).
        Route::get('{event}', 'show')->name('show');
        Route::get('{event}/tickets', 'tickets')->name('tickets');
        Route::put('{event}', 'update')->name('update');
        Route::post('{event}/open', 'open')->name('open');
        Route::post('{event}/close', 'close')->name('close');
        Route::post('{event}/cancel', 'cancel')->name('cancel');
        Route::post('{event}/held', 'held')->name('held');
        Route::post('{event}/duplicate', 'duplicate')->name('duplicate');
        Route::put('{event}/admins', 'admins')->name('admins');
        Route::post('{event}/artwork', 'artwork')->name('artwork');
        Route::post('{event}/ticket-types', 'addType')->name('ticket-types.store');
        Route::put('{event}/ticket-types/{type}', 'updateType')->name('ticket-types.update');
        Route::post('{event}/sales', 'sell')->name('sales.store');
    });

// An event's committee, tasks, money, sponsors and donations. Same people as above: EventAccess::canManage decides per event.
Route::middleware(['auth', 'role:super-admin|treasurer|event-admin'])
    ->prefix('admin/events/{event}')
    ->name('admin.events.')
    ->group(function () {
        Route::controller(EventCommitteeController::class)->group(function () {
            Route::get('committee', 'index')->name('committee');
            Route::post('committee', 'store')->name('committee.store');
            Route::put('committee/{member}', 'update')->name('committee.update');
            Route::delete('committee/{member}', 'destroy')->name('committee.destroy');
        });
        Route::controller(EventTaskController::class)->group(function () {
            Route::get('tasks', 'index')->name('tasks');
            Route::post('tasks', 'store')->name('tasks.store');
            Route::put('tasks/{task}', 'update')->name('tasks.update');
            Route::put('tasks/{task}/assignee', 'assign')->name('tasks.assign');
            Route::put('tasks/{task}/status', 'status')->name('tasks.status');
            Route::delete('tasks/{task}', 'destroy')->name('tasks.destroy');
        });
        Route::controller(EventMoneyController::class)->group(function () {
            Route::get('money', 'index')->name('money');
            Route::post('budget', 'addBudgetLine')->name('budget.store');
            Route::put('budget/{line}', 'updateBudgetLine')->name('budget.update');
            Route::delete('budget/{line}', 'deleteBudgetLine')->name('budget.destroy');
            Route::post('expenses', 'recordExpense')->name('expenses.store');
            Route::post('expenses/{expense}/verify', 'verifyExpense')->name('expenses.verify');
            Route::post('expenses/{expense}/void', 'voidExpense')->name('expenses.void');
            Route::get('expenses/{expense}/receipt', 'receipt')->name('expenses.receipt');
        });
        Route::controller(EventSupportController::class)->group(function () {
            Route::get('sponsors', 'index')->name('sponsors');
            Route::post('fundraising', 'link')->name('fundraising.link');
            Route::post('packages', 'addPackage')->name('packages.store');
            Route::put('packages/{package}', 'updatePackage')->name('packages.update');
            Route::delete('packages/{package}', 'deletePackage')->name('packages.destroy');
            Route::post('pledges', 'pledge')->name('pledges.store');
            Route::post('pledges/{pledge}/void', 'voidPledge')->name('pledges.void');
            Route::put('benefits/{benefit}', 'benefit')->name('benefits.update');
            Route::post('contributions', 'contribute')->name('contributions.store');
            Route::post('contributions/{contribution}/void', 'voidContribution')->name('contributions.void');
        });
        Route::controller(EventRunSheetController::class)->group(function () {
            Route::get('run-sheet', 'index')->name('run-sheet');
            Route::get('run-sheet.pdf', 'pdf')->name('run-sheet.pdf');
            Route::post('run-sheet', 'store')->name('run-sheet.store');
            Route::put('run-sheet/{item}', 'update')->name('run-sheet.update');
            Route::delete('run-sheet/{item}', 'destroy')->name('run-sheet.destroy');
        });
        Route::controller(EventDocumentController::class)->group(function () {
            Route::get('documents', 'index')->name('documents');
            Route::post('documents', 'store')->name('documents.store');
            Route::get('documents/{document}', 'download')->name('documents.download');
            Route::delete('documents/{document}', 'destroy')->name('documents.destroy');
        });
        Route::controller(EventNoticesController::class)->group(function () {
            Route::get('notices', 'index')->name('notices');
            Route::post('announce', 'announce')->name('announce');
        });
        Route::controller(EventReportController::class)->group(function () {
            Route::get('reports', 'index')->name('reports');
            Route::get('reports/statement.pdf', 'statement')->name('reports.statement');
            Route::get('reports/{report}.csv', 'export')->name('reports.export')
                ->whereIn('report', ['participants', 'no-shows', 'sales', 'expenses', 'sponsors']);
        });
    });

// Events side by side. Event admins see only their own events (EventAccess::eventsShownTo).
Route::middleware(['auth', 'role:super-admin|treasurer|event-admin'])
    ->prefix('admin/reports')
    ->name('admin.reports.')
    ->controller(EventsReportController::class)
    ->group(function () {
        Route::get('events', 'index')->name('events');
        Route::get('events.csv', 'export')->name('events.export');
    });

// The association's books (docs/design/accounts-plan.md). Who may keep or only see them is decided by Accounts\UseCases\AccountsAccess.
Route::middleware(['auth', 'role:super-admin|treasurer|finance-reviewer'])
    ->prefix('admin/accounts')
    ->name('admin.accounts.')
    ->group(function () {
        Route::controller(AccountsController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('books/{account}', 'book')->name('books.show');
            Route::get('books/{account}/book.pdf', 'bookPdf')->name('books.pdf');
            Route::get('entries/{entry}', 'entry')->name('entries.show');
            Route::get('entries/{entry}/evidence', 'evidence')->name('entries.evidence');
            Route::get('entries/{entry}/receipt.pdf', 'receiptPdf')->name('entries.receipt');
            Route::get('trial-balance', 'trialBalance')->name('trial-balance');
            Route::post('receipts', 'receive')->name('receipts.store');
            Route::post('payments', 'pay')->name('payments.store');
            Route::post('transfers', 'transfer')->name('transfers.store');
            Route::post('payouts', 'payout')->name('payouts.store');
            Route::post('fund-transfers', 'fundTransfer')->name('fund-transfers.store');
            Route::post('adjustments', 'adjust')->name('adjustments.store');
            Route::post('entries/{entry}/reverse', 'reverse')->name('entries.reverse');
            Route::post('entries/{entry}/sign-off', 'signOff')->name('entries.sign-off');
        });
        Route::controller(AccountsSetupController::class)->group(function () {
            Route::get('setup', 'index')->name('setup');
            Route::post('opening', 'opening')->name('opening.store');
            Route::post('money-accounts', 'addAccount')->name('money-accounts.store');
            Route::put('money-accounts/{account}', 'updateAccount')->name('money-accounts.update');
            Route::post('restricted-funds', 'addFund')->name('restricted-funds.store');
            Route::post('backfill', 'backfill')->name('backfill');
        });
        Route::controller(BankController::class)->group(function () {
            Route::get('bank/{account}', 'show')->name('bank.show');
            Route::post('bank/{account}/statements', 'upload')->name('bank.statements.store');
            Route::post('bank/{account}/matches', 'match')->name('bank.matches.store');
            Route::post('bank/{account}/in-opening', 'inOpening')->name('bank.in-opening');
            Route::delete('bank/matches/{match}', 'unmatch')->name('bank.matches.destroy');
            Route::post('bank/lines/{line}/entry', 'enterLine')->name('bank.lines.entry');
            Route::post('bank/{account}/reconciliations/{month}', 'reconcile')->name('bank.reconcile');
            Route::post('reconciliations/{reconciliation}/sign-off', 'signOffReconciliation')->name('reconciliations.sign-off');
        });
        Route::controller(CashCountController::class)->group(function () {
            Route::get('cash-counts', 'index')->name('cash-counts.index');
            Route::post('cash-counts', 'store')->name('cash-counts.store');
            Route::post('cash-counts/{count}/sign-off', 'signOff')->name('cash-counts.sign-off');
        });
        Route::controller(PaymentApprovalController::class)->group(function () {
            Route::get('approvals', 'index')->name('approvals.index');
            Route::get('approvals/{approval}/evidence', 'evidence')->name('approvals.evidence');
            Route::post('approvals/{approval}/approve', 'approve')->name('approvals.approve');
            Route::post('approvals/{approval}/reject', 'reject')->name('approvals.reject');
            Route::post('approvals/{approval}/withdraw', 'withdraw')->name('approvals.withdraw');
        });
        Route::controller(MonthController::class)->group(function () {
            Route::get('months', 'index')->name('months.index');
            Route::post('months/{month}/close', 'close')->name('months.close');
            Route::post('months/{month}/sign-off', 'signOff')->name('months.sign-off');
            Route::post('months/{month}/reopen', 'reopen')->name('months.reopen');
        });
        Route::controller(LoanController::class)->group(function () {
            Route::get('loans', 'index')->name('loans.index');
            Route::post('loans', 'store')->name('loans.store');
            Route::post('loans/{loan}/repayments', 'repay')->name('loans.repay');
            Route::post('loans/{loan}/forgive', 'forgive')->name('loans.forgive');
        });
        Route::controller(AdvanceController::class)->group(function () {
            Route::get('advances', 'index')->name('advances.index');
            Route::post('advances', 'store')->name('advances.store');
            Route::get('advances/{advance}/agreement', 'agreement')->name('advances.agreement');
            Route::post('advances/{advance}/payments', 'pay')->name('advances.pay');
            Route::post('advances/{advance}/refunds', 'refund')->name('advances.refund');
            Route::post('advances/{advance}/bills', 'settle')->name('advances.settle');
        });
        Route::controller(GiftInKindController::class)->group(function () {
            Route::get('gifts-in-kind', 'index')->name('gifts-in-kind.index');
            Route::post('gifts-in-kind', 'store')->name('gifts-in-kind.store');
        });
        Route::controller(EquipmentController::class)->group(function () {
            Route::get('equipment', 'index')->name('equipment.index');
            Route::post('equipment', 'store')->name('equipment.store');
            Route::post('equipment/{item}/holder', 'handOver')->name('equipment.hand-over');
            Route::post('equipment/{item}/disposal', 'dispose')->name('equipment.dispose');
        });
        Route::controller(ImportController::class)->group(function () {
            Route::get('imports', 'index')->name('imports.index');
            Route::post('imports/draft', 'draft')->name('imports.draft');
            Route::post('imports', 'store')->name('imports.store');
            Route::post('imports/{import}/sign-off', 'signOff')->name('imports.sign-off');
        });
        Route::controller(YearEndController::class)->group(function () {
            Route::get('year-end', 'index')->name('year-end.index');
            Route::post('year-end/{year}/adjustments', 'adjust')->whereNumber('year')->name('year-end.adjustments.store');
            Route::post('year-end/adjustments/{entry}/withdraw', 'withdraw')->name('year-end.adjustments.withdraw');
            Route::post('year-end/{year}/close', 'close')->whereNumber('year')->name('year-end.close');
            Route::post('year-end/{year}/sign-off', 'signOff')->whereNumber('year')->name('year-end.sign-off');
        });
    });

// The reports. Committee members read the statements too; the interactors keep the trial balance,
// the ledger and the registers to those who keep or check the books.
Route::middleware(['auth', 'role:super-admin|treasurer|finance-reviewer|committee-member'])
    ->prefix('admin/accounts/reports')
    ->name('admin.accounts.reports.')
    ->controller(ReportController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('accounts/{year}.{format}', 'accounts')->whereNumber('year')->whereIn('format', ['pdf', 'xlsx'])->name('accounts');
        Route::get('{report}', 'show')->name('show');
        Route::get('{report}/download.{format}', 'download')->whereIn('format', ['pdf', 'xlsx'])->name('download');
    });

// Cash a person holds for the association, and handing it over. Anyone in the admin portal may open it;
// who may start, confirm or cancel a handover is decided by the interactors.
Route::middleware(['auth', 'admin-portal'])
    ->prefix('admin/my-cash')
    ->name('admin.my-cash.')
    ->controller(MyCashController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('handovers', 'start')->name('handovers.store');
        Route::post('handovers/{handover}/confirm', 'confirm')->name('handovers.confirm');
        Route::post('handovers/{handover}/cancel', 'cancel')->name('handovers.cancel');
    });

// An event's fund. Those who manage the event see it too (AccountsAccess::canSeeEventFund).
Route::middleware(['auth', 'role:super-admin|treasurer|finance-reviewer|event-admin'])
    ->prefix('admin/accounts/events/{event}')
    ->name('admin.accounts.events.')
    ->controller(EventFundController::class)
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('fund.pdf', 'pdf')->name('pdf');
    });

// The earlier address, kept so bookmarks still work.
Route::redirect('admin/sponsors', '/admin/supporters', 301);

// Who holds each office. Super admin and member are not handed out here (Role::hiddenFromRolesPage()).
Route::middleware(['auth', 'role:super-admin'])
    ->prefix('admin/roles')
    ->name('admin.roles.')
    ->controller(RoleController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{role}/users', 'assign')->name('assign');
        Route::delete('{role}/users/{user}', 'remove')->name('remove');
    });
