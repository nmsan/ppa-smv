<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\RegisterImport\ImportReport;
use App\Membership\UseCases\RegisterImport\RegisterRow;
use App\Membership\UseCases\RegisterImport\RegisterRowCleaner;
use Illuminate\Support\Facades\DB;

/**
 * Brings the old Google Sheet register into the platform. Safe to run again:
 * people whose membership number is already in the platform are skipped.
 */
final readonly class ImportLegacyMembersInteractor
{
    public function __construct(private RegisterRowCleaner $cleaner) {}

    /** @param  iterable<RegisterRow>  $rows */
    public function execute(iterable $rows, bool $dryRun = false): ImportReport
    {
        $report = new ImportReport;
        $seenNumbers = [];
        $seenNics = [];

        DB::transaction(function () use ($rows, $dryRun, $report, &$seenNumbers, &$seenNics): void {
            foreach ($rows as $row) {
                $clean = $this->cleaner->clean($row);
                if ($clean === null) {
                    $report->emptyRows++;

                    continue;
                }

                $number = $clean->number?->value;
                if ($number !== null && (isset($seenNumbers[$number]) || Member::query()->where('membership_number', $number)->exists())) {
                    isset($seenNumbers[$number])
                        ? $report->note($clean->line, $number, 'same membership number appears twice in the sheet; second row skipped')
                        : $report->alreadyImported++;

                    continue;
                }

                $nic = $clean->nic;
                if ($nic !== null && (isset($seenNics[$nic]) || Member::query()->withNic($nic)->exists())) {
                    $report->note($clean->line, $number, 'NIC already belongs to another member; left empty');
                    $nic = null;
                }

                foreach ($clean->issues as $issue) {
                    $report->note($clean->line, $number, $issue);
                }

                $member = Member::fromRegister(
                    $clean->number, $clean->category, $clean->fullName, $clean->email, $clean->phone, $nic,
                    $clean->batch, $clean->profile, $clean->registeredAt ?? now(),
                );

                if (! $dryRun) {
                    $member->save();
                }

                $number !== null ? $seenNumbers[$number] = true : $report->asApplicants++;
                if ($nic !== null) {
                    $seenNics[$nic] = true;
                }
                $report->imported++;
            }
        });

        return $report;
    }
}
