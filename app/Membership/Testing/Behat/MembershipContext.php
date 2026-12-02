<?php

declare(strict_types=1);

namespace App\Membership\Testing\Behat;

use App\Foundation\Testing\Behat\ModuleContext;
use App\IAM\Entities\Models\User;
use Behat\Gherkin\Node\TableNode;
use Illuminate\Support\Str;

/**
 * Members, applicants and plans as they already are when a scenario starts.
 * Each member's id is remembered as {member.<first name>} (lower case).
 */
final class MembershipContext extends ModuleContext
{
    /**
     * Columns: name, number, batch (A/L year), status, category, email, nic, login
     * (the email of a login it belongs to). Only name is required.
     *
     * @Given the following members exist:
     */
    public function theFollowingMembersExist(TableNode $members): void
    {
        foreach ($members->getHash() as $index => $row) {
            $id = (string) Str::ulid();
            $nic = $this->blankToNull($row['nic'] ?? null) ?? sprintf('1990%08d', $index + 1);
            $batch = (int) ($this->blankToNull($row['batch'] ?? null) ?? 2010);
            $login = $this->blankToNull($row['login'] ?? null);

            $this->pages->app()['db']->table('members')->insert([
                'id' => $id,
                'user_id' => $login ? User::query()->where('email', $login)->value('id') : null,
                'membership_number' => $this->blankToNull($row['number'] ?? null),
                'full_name' => $row['name'],
                'email' => $this->blankToNull($row['email'] ?? null) ?? Str::slug($row['name']).'@example.test',
                'phone' => '0771234567',
                'nic' => encrypt($nic, false),
                'nic_hash' => hash_hmac('sha256', strtoupper($nic), (string) config('app.key')),
                'ol_year' => $batch - 3,
                'al_year' => $batch,
                'batch_key' => $batch,
                'category' => $this->blankToNull($row['category'] ?? null) ?? 'annual',
                'status' => $this->blankToNull($row['status'] ?? null) ?? 'active',
                'source' => 'application',
                'applied_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->pages->remember('member.'.Str::lower(strtok($row['name'], ' ')), $id);
        }
    }
}
