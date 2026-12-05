<?php

declare(strict_types=1);

namespace App\Fundraising\Testing\Behat;

use App\Foundation\Entities\Money;
use App\Foundation\Testing\Behat\ModuleContext;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\Entities\SupporterKind;
use App\Membership\Entities\Models\Member;
use Behat\Gherkin\Node\TableNode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Supporter accounts and their ledgers as they already are when a scenario
 * starts. Each supporter's id is remembered as {supporter.<first word>} (lower case).
 */
final class FundraisingContext extends ModuleContext
{
    /**
     * Columns: name, kind (business/individual), member (a membership number),
     * shown (yes/no), note (the public note), email. Only name is required.
     *
     * @Given the following supporters exist:
     */
    public function theFollowingSupportersExist(TableNode $supporters): void
    {
        foreach ($supporters->getHash() as $row) {
            $number = $this->blankToNull($row['member'] ?? null);
            $member = $number ? Member::query()->where('membership_number', $number)->firstOrFail() : null;

            $supporter = Supporter::open($row['name'], SupporterKind::from($this->blankToNull($row['kind'] ?? null) ?? 'business'), [
                'public_note' => $this->blankToNull($row['note'] ?? null),
                'email' => $this->blankToNull($row['email'] ?? null),
                'show_publicly' => ($row['shown'] ?? 'yes') !== 'no',
            ], $member);
            $supporter->save();

            $this->pages->remember('supporter.'.Str::lower((string) strtok($row['name'], ' ')), $supporter->id);
        }
    }

    /**
     * Columns: supporter (a name), type (sponsorship/donation), amount (rupees),
     * event (a name, made if new), received (a date), voided (a reason).
     *
     * @Given the following contributions exist:
     */
    public function theFollowingContributionsExist(TableNode $contributions): void
    {
        foreach ($contributions->getHash() as $row) {
            $event = $this->blankToNull($row['event'] ?? null);
            $received = $this->blankToNull($row['received'] ?? null);

            $line = Contribution::record(
                Supporter::query()->named($row['supporter'])->firstOrFail(),
                ContributionType::from($this->blankToNull($row['type'] ?? null) ?? 'sponsorship'),
                $event ? FundraisingEvent::called($event) : null,
                Money::fromRupees((int) str_replace(',', '', $row['amount'])),
                $received ? CarbonImmutable::parse($received) : null,
                null, null, null,
            );
            $line->save();

            if ($reason = $this->blankToNull($row['voided'] ?? null)) {
                $line->forceFill(['voided_at' => now(), 'void_reason' => $reason])->save();
            }
        }
    }
}
