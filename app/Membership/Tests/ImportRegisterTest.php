<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Foundation\Testing\TestCase;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

final class ImportRegisterTest extends TestCase
{
    /** @return array<string, mixed> */
    private function file(): string
    {
        return __DIR__.'/fixtures/register-sample.csv';
    }

    #[Test]
    public function when_the_register_is_imported_then_it_is_cleaned_and_problems_are_reported(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()])
            ->expectsOutputToContain('Import finished.')
            ->assertSuccessful();

        $this->assertSame(7, Member::query()->count());

        $two = Member::query()->where('membership_number', 'M-002')->first();
        $this->assertSame('Test Person Two', $two->full_name);
        $this->assertSame(MembershipStatus::Approved->value, $two->status->value);
        $this->assertSame('register', $two->source);
        $this->assertSame('two@example.test', $two->email);
        $this->assertSame('Sri Lanka', $two->country);
        $this->assertSame(2017, $two->batch_key);
        $this->assertSame('199812345678', $two->nic);
        $this->assertNotSame('199812345678', $two->getRawOriginal('nic'));

        $this->assertSame('honorary', Member::query()->where('membership_number', 'M-001')->value('category')->value);
        $this->assertSame(2000, Member::query()->where('membership_number', 'M-004')->value('batch_key'));
        $this->assertSame(2006, Member::query()->where('membership_number', 'M-005')->value('batch_key'));
        $this->assertNull(Member::query()->where('membership_number', 'M-006')->value('nic')); // duplicate NIC

        $applicant = Member::query()->whereNull('membership_number')->first();
        $this->assertSame('Test Applicant Without Number', $applicant->full_name);
        $this->assertSame(MembershipStatus::Applied->value, $applicant->status->value);
    }

    #[Test]
    public function when_the_register_is_imported_then_columns_we_do_not_keep_are_never_read(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()]);

        $this->assertFalse(Schema::hasColumn('members', 'address'));
        $this->assertStringNotContainsString('SHOULD NOT BE IMPORTED', Member::query()->get()->toJson());
    }

    #[Test]
    public function when_the_import_runs_again_then_no_duplicates_are_made(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()]);
        $this->artisan('members:import-register', ['file' => $this->file()])->assertSuccessful();

        $this->assertSame(6, Member::query()->whereNotNull('membership_number')->count());
    }

    #[Test]
    public function when_it_is_a_dry_run_then_nothing_is_saved(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file(), '--dry-run' => true])
            ->expectsOutputToContain('Dry run: nothing was saved.')
            ->assertSuccessful();

        $this->assertSame(0, Member::query()->count());
    }

    #[Test]
    public function when_members_are_approved_after_the_import_then_numbers_continue(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()]);

        $next = Member::nextNumber();
        $this->assertSame('M-007', (string) $next);
    }
}
