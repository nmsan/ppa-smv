<?php

declare(strict_types=1);

namespace App\Membership\Testing\Behat;

use App\Foundation\Testing\Behat\ModuleContext;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPlan;
use Behat\Gherkin\Node\TableNode;
use Illuminate\Support\Str;

/**
 * Members, applicants and plans as they already are when a scenario starts.
 * Each member's id is remembered as {member.<first name>} (lower case).
 */
final class MembershipContext extends ModuleContext
{
    /**
     * Columns: name, number, batch (A/L year), status, category, email, nic,
     * login (the email of a login it belongs to), source. Only name is required.
     *
     * @Given the following members exist:
     */
    public function theFollowingMembersExist(TableNode $members): void
    {
        foreach ($members->getHash() as $index => $row) {
            $batch = (int) ($this->blankToNull($row['batch'] ?? null) ?? 2010);
            $login = $this->blankToNull($row['login'] ?? null);

            $member = Member::factory()->inBatch($batch)->create([
                'full_name' => $row['name'],
                'membership_number' => $this->blankToNull($row['number'] ?? null),
                'user_id' => $login ? User::query()->where('email', $login)->value('id') : null,
                'email' => $this->blankToNull($row['email'] ?? null) ?? Str::slug($row['name']).'@example.test',
                'nic' => $this->blankToNull($row['nic'] ?? null) ?? sprintf('1990%08d', $index + 1),
                'category' => MembershipCategory::from($this->blankToNull($row['category'] ?? null) ?? 'annual'),
                'status' => MembershipStatus::from($this->blankToNull($row['status'] ?? null) ?? 'active'),
                'source' => $this->blankToNull($row['source'] ?? null) ?? Member::FROM_APPLICATION,
            ]);

            $this->pages->remember('member.'.Str::lower((string) strtok($row['name'], ' ')), $member->id);
        }
    }

    /** @Given the :category plan is closed to new requests */
    public function thePlanIsClosed(string $category): void
    {
        MembershipPlan::query()->where('category', $category)->update(['active' => false]);
    }
}
