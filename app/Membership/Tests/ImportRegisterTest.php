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
    public function imports_the_register_cleaning_what_it_can_and_reporting_the_rest(): void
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
    public function never_reads_the_columns_the_platform_does_not_keep(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()]);

        $this->assertFalse(Schema::hasColumn('members', 'address'));
        $this->assertStringNotContainsString('SHOULD NOT BE IMPORTED', Member::query()->get()->toJson());
    }

    #[Test]
    public function can_be_run_again_without_creating_duplicates(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()]);
        $this->artisan('members:import-register', ['file' => $this->file()])->assertSuccessful();

        $this->assertSame(6, Member::query()->whereNotNull('membership_number')->count());
    }

    #[Test]
    public function saves_nothing_in_a_dry_run(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file(), '--dry-run' => true])
            ->expectsOutputToContain('Dry run: nothing was saved.')
            ->assertSuccessful();

        $this->assertSame(0, Member::query()->count());
    }

    #[Test]
    public function continues_membership_numbers_after_the_imported_ones(): void
    {
        $this->artisan('members:import-register', ['file' => $this->file()]);

        $next = Member::nextNumber();
        $this->assertSame('M-007', (string) $next);
    }
}
