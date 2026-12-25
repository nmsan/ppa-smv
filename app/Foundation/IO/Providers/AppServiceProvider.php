<?php

declare(strict_types=1);

namespace App\Foundation\IO\Providers;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\Entities\Models\BankReconciliation;
use App\Accounts\Entities\Models\BankStatement;
use App\Accounts\Entities\Models\CashCount;
use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\Entities\Models\FinancialYearRecord;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\LedgerImport;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\IO\Reports\DompdfAccountsPdfRenderer;
use App\Accounts\IO\Reports\XlsxAccountsSpreadsheetWriter;
use App\Accounts\IO\Statements\SpreadsheetSheetReader;
use App\Accounts\IO\Statements\SpreadsheetStatementReader;
use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Contracts\AccountsSpreadsheetWriter;
use App\Accounts\UseCases\Contracts\BankStatementReader;
use App\Accounts\UseCases\Contracts\SheetReader;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventBudgetLine;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventDocument;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\EventScheduleItem;
use App\Events\Entities\Models\EventTask;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\IO\Mail\LaravelEventNotifier;
use App\Events\IO\Mail\LaravelTicketMailer;
use App\Events\IO\Reports\DompdfEventPdfRenderer;
use App\Events\IO\Storage\PrivateDiskDocumentStore;
use App\Events\IO\Storage\PrivateDiskReceiptStore;
use App\Events\IO\Tickets\DrawnTicketRenderer;
use App\Events\UseCases\Contracts\DocumentStore;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Contracts\EventPdfRenderer;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Contracts\TicketRenderer;
use App\Foundation\IO\Payments\DisabledPaymentGateway;
use App\Foundation\IO\Payments\FakePaymentGateway;
use App\Foundation\IO\Storage\PublicDiskImageStore;
use App\Foundation\UseCases\Contracts\ImageStore;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\PledgeBenefit;
use App\Fundraising\Entities\Models\SponsorshipPackage;
use App\Fundraising\Entities\Models\SponsorshipPledge;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPayment;
use App\Membership\IO\Notifications\LogNotifier;
use App\Membership\UseCases\Contracts\Notifier;
use App\Website\Entities\Models\ContentEntry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Stable names stored in polymorphic columns (activity_log.subject_type and
     * causer_type, model_has_roles.model_type) instead of class names, so models
     * can move between modules without breaking stored rows. Keep in step with
     * the 2026_12_02 migration that rewrote the old class names.
     */
    public const MORPH_MAP = [
        'user' => User::class,
        'member' => Member::class,
        'supporter' => Supporter::class,
        'contribution' => Contribution::class,
        'fundraising_event' => FundraisingEvent::class,
        'sponsorship_package' => SponsorshipPackage::class,
        'sponsorship_pledge' => SponsorshipPledge::class,
        'pledge_benefit' => PledgeBenefit::class,
        'content_entry' => ContentEntry::class,
        'event' => Event::class,
        'ticket_type' => TicketType::class,
        'ticket_sale' => TicketSale::class,
        'ticket' => Ticket::class,
        'ticket_order' => TicketOrder::class,
        'event_committee_member' => EventCommitteeMember::class,
        'event_task' => EventTask::class,
        'event_budget_line' => EventBudgetLine::class,
        'event_expense' => EventExpense::class,
        'event_schedule_item' => EventScheduleItem::class,
        'event_document' => EventDocument::class,
        'ledger_account' => LedgerAccount::class,
        'fund' => Fund::class,
        'journal_entry' => JournalEntry::class,
        'journal_line' => JournalLine::class,
        'cash_handover' => CashHandover::class,
        'accounting_period' => AccountingPeriod::class,
        'cash_count' => CashCount::class,
        'bank_statement' => BankStatement::class,
        'bank_match' => BankMatch::class,
        'bank_reconciliation' => BankReconciliation::class,
        'payment_approval' => PaymentApproval::class,
        'loan' => Loan::class,
        'supplier_advance' => SupplierAdvance::class,
        'equipment_item' => EquipmentItem::class,
        'financial_year' => FinancialYearRecord::class,
        'ledger_import' => LedgerImport::class,
        'membership_payment' => MembershipPayment::class,
    ];

    /** Use-case contracts and the adapters that implement them. */
    public $singletons = [
        ImageStore::class => PublicDiskImageStore::class,
        Notifier::class => LogNotifier::class,
        TicketRenderer::class => DrawnTicketRenderer::class,
        EventPdfRenderer::class => DompdfEventPdfRenderer::class,
        DocumentStore::class => PrivateDiskDocumentStore::class,
        TicketMailer::class => LaravelTicketMailer::class,
        EventNotifier::class => LaravelEventNotifier::class,
        ReceiptStore::class => PrivateDiskReceiptStore::class,
        AccountsPdfRenderer::class => DompdfAccountsPdfRenderer::class,
        AccountsSpreadsheetWriter::class => XlsxAccountsSpreadsheetWriter::class,
        BankStatementReader::class => SpreadsheetStatementReader::class,
        SheetReader::class => SpreadsheetSheetReader::class,
    ];

    public function register(): void
    {
        // The fake gateway hands out tickets without money moving, so it is used
        // only in development and tests, whatever the configuration says.
        $this->app->singleton(PaymentGateway::class, fn ($app) => match (true) {
            config('payments.gateway') === 'fake' && $app->environment('local', 'testing') => new FakePaymentGateway,
            default => new DisabledPaymentGateway,
        });
    }

    public function boot(): void
    {
        Relation::enforceMorphMap(self::MORPH_MAP);
    }
}
