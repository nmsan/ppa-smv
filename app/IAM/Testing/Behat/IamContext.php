<?php

declare(strict_types=1);

namespace App\IAM\Testing\Behat;

use App\Foundation\Testing\Behat\ModuleContext;
use App\IAM\Entities\Models\User;
use Behat\Gherkin\Node\TableNode;
use PHPUnit\Framework\Assert;

/**
 * Logins and signing in. Every login made here has the password "password";
 * its id is remembered as {login.<email>}.
 */
final class IamContext extends ModuleContext
{
    /** @Given the following logins exist: */
    public function theFollowingLoginsExist(TableNode $logins): void
    {
        foreach ($logins->getHash() as $row) {
            $this->createLogin($row['email'], $row['name'] ?? null, $this->listOf($row['roles'] ?? ''));
        }
    }

    /** @Given I am signed in as :email */
    public function iAmSignedInAs(string $email): void
    {
        $user = User::query()->where('email', $email)->first();
        Assert::assertNotNull($user, "No login {$email}.");

        $this->pages->signIn($user);
    }

    /**
     * A login made on the spot, for scenarios where who it is does not matter.
     *
     * @Given /^I am signed in as an? (super admin|membership secretary|batch representative|treasurer|finance reviewer|content editor|committee member|member)$/
     */
    public function iAmSignedInWithRole(string $role): void
    {
        $email = str_replace(' ', '-', $role).'@ppa.test';
        $this->pages->signIn($this->createLogin($email, ucfirst($role), [str_replace(' ', '-', $role)]));
    }

    /** @Given I am signed in as a past pupil without any role */
    public function iAmSignedInWithoutRole(): void
    {
        $this->pages->signIn($this->createLogin('pupil@ppa.test', 'Past Pupil', []));
    }

    /** @Then the roles offered should be :roles */
    public function theRolesOfferedShouldBe(string $roles): void
    {
        $offered = array_column((array) ($this->pages->props()['roles'] ?? []), 'name');
        sort($offered);

        Assert::assertSame($this->listOf($roles), $offered);
    }

    /** @param  list<string>  $roles */
    private function createLogin(string $email, ?string $name, array $roles): User
    {
        $user = User::factory()->create([
            'name' => $name ?? ucfirst(strstr($email, '@', true)),
            'email' => $email,
        ]);
        $user->syncRoles($roles);

        $this->pages->remember("login.{$email}", (string) $user->id);

        return $user;
    }
}
