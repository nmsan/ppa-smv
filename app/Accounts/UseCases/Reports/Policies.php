<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use App\Accounts\UseCases\Years;

/**
 * The accounting policies the committee agreed, printed with the yearly
 * accounts. The code cites them by number ("accounting policy 6"), so a
 * change in wording keeps the numbers.
 */
final readonly class Policies
{
    public function report(): Report
    {
        $month = date('F', mktime(0, 0, 0, Years::startMonth(), 1));
        $limit = config('accounts.equipment_limit');
        $policies = [
            'Basis' => 'The books are kept as money moves (cash basis). At the year end the treasurer adds known unpaid bills and money owed to the association; those adjustments are taken out on the first day of the next year.',
            'Financial year' => "The financial year starts on 1 {$month}.",
            'Gross amounts' => 'Income and costs are recorded in full, never netted. A provider\'s fee, a cost paid from takings or a loan repaid from takings is its own line.',
            'Membership fees' => 'Membership fees, including life membership, are income in the year they are received.',
            'Pledges' => 'Pledges are not income until the money arrives; they are listed as outstanding.',
            'Gifts in kind' => 'Gifts in kind that replace something the association would otherwise have bought are recorded at the value agreed by the treasurer, as both income (Sponsorships in kind) and the matching cost. They are shown apart and never appear in receipts and payments.',
            'Equipment' => 'Equipment lasting more than a year'.($limit === null ? '' : ' and costing at least Rs. '.number_format((int) $limit)).' goes on the equipment register and the balance sheet at cost, without depreciation; cheaper items are spending.',
            'Restricted money' => 'Money given for a stated purpose is kept in its own fund and spent only on that purpose; money collected for someone else is held for them, not income.',
            'Loans' => 'Loans from members are interest-free unless agreed in writing. A loan the lender forgives becomes a donation on the day it is forgiven.',
            'Foreign money' => 'Money received in another currency is recorded at the rupees received.',
        ];
        $rows = [];
        $n = 1;
        foreach ($policies as $name => $text) {
            $rows[] = ReportRow::line([$n++.'. '.$name, $text]);
        }

        return new Report('policies', 'Accounting policies', 'As agreed by the committee', [
            ReportTable::of(null, ['Policy' => ReportTable::TEXT, '' => ReportTable::TEXT], $rows),
        ]);
    }
}
