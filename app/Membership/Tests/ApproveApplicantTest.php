<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use App\Membership\Testing\SpyNotifier;
use App\Membership\UseCases\ApproveApplicantInteractor;
use App\Membership\UseCases\Contracts\Notifier;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\ApproveApplicantRequest;
use PHPUnit\Framework\Attributes\Test;

final class ApproveApplicantTest extends TestCase
{
    private SpyNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Notifier::class, $this->notifier = new SpyNotifier);
    }

    private function approve(User $user, Member $applicant): Member
    {
        return app(ApproveApplicantInteractor::class)->execute($user, $applicant->id, new ApproveApplicantRequest);
    }

    private function holding(Role $role, ?int $ownBatch = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        if ($ownBatch !== null) {
            Member::factory()->linkedTo($user)->inBatch($ownBatch)->numbered('M-001')->create();
        }

        return $user;
    }

    #[Test]
    public function when_the_secretary_approves_then_any_batch_is_fine_and_the_member_is_told(): void
    {
        $applicant = Member::factory()->applicant()->inBatch(1999)->create();

        $approved = $this->approve($this->holding(Role::MembershipSecretary), $applicant);

        $this->assertSame('M-001', $approved->membership_number);
        $this->assertSame(['membership.approved'], $this->notifier->templates());
    }

    #[Test]
    public function when_a_batch_representative_approves_their_own_batch_then_it_is_approved(): void
    {
        $rep = $this->holding(Role::BatchRepresentative, ownBatch: 2017);
        $applicant = Member::factory()->applicant()->inBatch(2017)->create();

        $this->assertSame('M-002', $this->approve($rep, $applicant)->membership_number);
    }

    #[Test]
    public function when_a_batch_representative_approves_another_batch_then_it_is_refused(): void
    {
        $rep = $this->holding(Role::BatchRepresentative, ownBatch: 2017);
        $applicant = Member::factory()->applicant()->inBatch(2005)->create();

        $this->expectExceptionObject(MembershipException::notYourBatch());
        $this->approve($rep, $applicant);
    }

    #[Test]
    public function when_someone_without_an_office_approves_then_it_is_refused(): void
    {
        $applicant = Member::factory()->applicant()->create();

        try {
            $this->approve($this->holding(Role::Member), $applicant);
            $this->fail('An ordinary member approved someone.');
        } catch (MembershipException $e) {
            $this->assertSame(403, $e->status());
        }
        $this->assertSame([], $this->notifier->sent);
    }

    #[Test]
    public function when_the_applicant_does_not_exist_then_it_is_not_found(): void
    {
        try {
            app(ApproveApplicantInteractor::class)->execute($this->holding(Role::SuperAdmin), 'missing', new ApproveApplicantRequest);
            $this->fail('A missing applicant was approved.');
        } catch (MembershipException $e) {
            $this->assertSame(404, $e->status());
        }
    }
}
