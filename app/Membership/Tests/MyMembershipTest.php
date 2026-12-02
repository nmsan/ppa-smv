<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class MyMembershipTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('members:import-register', ['file' => __DIR__.'/fixtures/register-sample.csv']);
        $this->user = User::factory()->create(['email' => 'two.new@example.test']);
    }

    #[Test]
    public function when_someone_is_not_a_member_then_they_can_join_or_find_their_record(): void
    {
        $this->actingAs($this->user)->get('/my-membership')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('member/my-membership')->where('membership', null));
    }

    #[Test]
    public function when_the_old_apply_address_is_opened_then_it_goes_to_my_membership(): void
    {
        $this->actingAs($this->user)->get('/apply')->assertRedirect('/my-membership');
    }

    #[Test]
    public function when_the_phone_number_matches_then_the_register_record_is_linked(): void
    {
        $this->actingAs($this->user)
            ->post('/my-membership/claim', ['membership_number' => 'm-2', 'phone' => '077 123 4567'])
            ->assertRedirect('/my-membership')
            ->assertSessionHas('success');

        $record = Member::query()->where('membership_number', 'M-002')->first();
        $this->assertSame($this->user->id, $record->user_id);
        $this->assertSame('two@example.test', $record->email); // the register's email is kept

        $this->get('/my-membership')->assertInertia(fn (Assert $page) => $page
            ->where('membership.number', 'M-002')
            ->where('membership.locked', true)
            ->where('membership.nic', '••••••••5678'));
    }

    #[Test]
    public function when_a_linked_record_has_no_email_then_the_accounts_is_used(): void
    {
        Member::query()->where('membership_number', 'M-003')->update(['phone' => '0712345678', 'email' => null]);

        $this->actingAs($this->user)->post('/my-membership/claim', ['membership_number' => 'M-003', 'nic' => '981234567v']);

        $this->assertSame('two.new@example.test', Member::query()->where('membership_number', 'M-003')->value('email'));
    }

    #[Test]
    public function when_a_claim_fails_for_any_reason_then_the_answer_is_the_same(): void
    {
        $message = 'We could not match those details to a membership record. Check your membership number, or contact the secretary.';

        $this->actingAs($this->user)->post('/my-membership/claim', ['membership_number' => 'M-999', 'phone' => '0771234567'])
            ->assertSessionHasErrors(['form' => $message]);
        $this->post('/my-membership/claim', ['membership_number' => 'M-002', 'phone' => '0779999999'])
            ->assertSessionHasErrors(['form' => $message]);

        Member::query()->where('membership_number', 'M-004')->update(['user_id' => User::factory()->create()->id, 'phone' => '0770001111']);
        $this->post('/my-membership/claim', ['membership_number' => 'M-004', 'phone' => '0770001111'])
            ->assertSessionHasErrors(['form' => $message]);

        $this->assertFalse(Member::query()->where('user_id', $this->user->id)->exists());
    }

    #[Test]
    public function when_claims_are_tried_too_often_then_they_are_limited(): void
    {
        $this->actingAs($this->user);
        foreach (range(1, 5) as $i) {
            $this->post('/my-membership/claim', ['membership_number' => 'M-002', 'phone' => "077000000{$i}"]);
        }

        $this->post('/my-membership/claim', ['membership_number' => 'M-002', 'phone' => '0771234567'])->assertStatus(429);
    }

    #[Test]
    public function when_a_member_updates_their_details_then_name_nic_and_batch_stay_locked(): void
    {
        $this->actingAs($this->user)->post('/my-membership/claim', ['membership_number' => 'M-002', 'phone' => '0771234567']);

        $this->put('/my-membership', [
            'full_name' => 'Someone Else', 'nic' => '200099999999', 'ol_year' => 1990, 'al_year' => 1993,
            'email' => 'new@example.test', 'phone' => '0712223333', 'whatsapp' => '+447700900123', 'country' => 'United Kingdom',
        ])->assertSessionHasNoErrors();

        $row = Member::query()->where('membership_number', 'M-002')->first();
        $this->assertSame('Test Person Two', $row->full_name);
        $this->assertSame('199812345678', $row->nic);
        $this->assertSame(2017, $row->batch_key);
        $this->assertSame('new@example.test', $row->email);
        $this->assertSame('0712223333', $row->phone);
        $this->assertSame('+447700900123', $row->whatsapp);
        $this->assertSame('United Kingdom', $row->country);
    }

    #[Test]
    public function when_an_applicant_updates_their_details_then_everything_can_change(): void
    {
        $this->actingAs($this->user)->post('/my-membership/apply', [
            'full_name' => 'New Person', 'email' => 'np@example.test', 'phone' => '0771112222', 'nic' => '200112345678', 'ol_year' => 2016, 'al_year' => 2019, 'category' => 'annual',
        ]);

        $this->put('/my-membership', ['full_name' => 'New Person Corrected', 'nic' => '200112345679', 'ol_year' => 2017, 'al_year' => 2020, 'phone' => '0771112222'])
            ->assertSessionHasNoErrors();

        $row = Member::query()->where('user_id', $this->user->id)->first();
        $this->assertSame('New Person Corrected', $row->full_name);
        $this->assertSame(2020, $row->batch_key);
        $this->assertSame('200112345679', $row->nic);
    }

    #[Test]
    public function when_a_linked_member_applies_again_then_it_is_refused(): void
    {
        $this->actingAs($this->user)->post('/my-membership/claim', ['membership_number' => 'M-002', 'phone' => '0771234567']);

        $this->post('/my-membership/apply', [
            'full_name' => 'X', 'email' => 'x@example.test', 'phone' => '0771112222', 'nic' => '200112345678', 'al_year' => 2019, 'category' => 'annual',
        ])->assertSessionHasErrors(['form' => 'You already have a membership record.']);
    }

    #[Test]
    public function when_the_nic_belongs_to_a_member_then_the_application_is_refused(): void
    {
        $this->actingAs($this->user)->post('/my-membership/apply', [
            'full_name' => 'X', 'email' => 'x@example.test', 'phone' => '0771112222', 'nic' => '199812345678', 'al_year' => 2019, 'category' => 'annual',
        ])->assertSessionHasErrors('form');
    }

    /** @return array<string, list<mixed>> */
    public static function when_phone_and_nic_are_typed_with_spaces_dashes_or_94_then_they_are_accepted_cases(): array
    {
        return [
            'spaces' => ['077 555 0101', '2000 5550 1010', '0775550101', '200055501010'],
            'dashes' => ['077-555-0101', '951234567v', '0775550101', '951234567V'],
            '+94' => ['+94 77 555 0101', '200055501010V', '0775550101', '200055501010'],
            'overseas' => ['+44 7700 900123', '200055501010', '+447700900123', '200055501010'],
        ];
    }

    #[Test]
    #[DataProvider('when_phone_and_nic_are_typed_with_spaces_dashes_or_94_then_they_are_accepted_cases')]
    public function when_phone_and_nic_are_typed_with_spaces_dashes_or_94_then_they_are_accepted(string $phone, string $nic, string $storedPhone, string $storedNic): void
    {
        $this->actingAs($this->user)->post('/my-membership/apply', [
            'full_name' => 'New Person', 'email' => 'np@example.test', 'phone' => $phone, 'nic' => $nic, 'al_year' => 2018, 'category' => 'annual',
        ])->assertSessionHasNoErrors()->assertRedirect('/my-membership');

        $row = Member::query()->where('user_id', $this->user->id)->first();
        $this->assertSame($storedPhone, $row->phone);
        $this->assertSame($storedNic, $row->nic);
        $this->assertSame('applied', $row->status->value);
    }

    #[Test]
    public function when_the_phone_number_is_clearly_wrong_then_it_is_refused(): void
    {
        $this->actingAs($this->user)->post('/my-membership/apply', [
            'full_name' => 'New Person', 'email' => 'np@example.test', 'phone' => '12345', 'nic' => '200055501010', 'al_year' => 2018, 'category' => 'annual',
        ])->assertSessionHasErrors('phone');
    }

    #[Test]
    public function when_the_page_was_open_too_long_then_it_asks_to_send_again(): void
    {
        // CSRF checks are switched off in tests, so raise the same error the expired token would.
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException);

        $this->actingAs($this->user)
            ->from('/my-membership')
            ->post('/_expired', ['full_name' => 'X'])
            ->assertRedirect('/my-membership')
            ->assertSessionHasErrors(['form' => 'For your security, the page had been open too long. Please press the button again to send it.']);
    }
}
