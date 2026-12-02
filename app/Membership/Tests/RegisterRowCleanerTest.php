<?php

declare(strict_types=1);

namespace App\Membership\Tests;

use App\Membership\Entities\MembershipCategory;
use App\Membership\UseCases\RegisterImport\RegisterRow;
use App\Membership\UseCases\RegisterImport\RegisterRowCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegisterRowCleanerTest extends TestCase
{
    private RegisterRowCleaner $cleaner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cleaner = new RegisterRowCleaner;
    }

    private function row(array $overrides = []): RegisterRow
    {
        return new RegisterRow(...array_merge([
            'line' => 5, 'membershipNumber' => 'M-010', 'category' => 'Annual', 'joinedVia' => 'Hard Copy', 'fee2024' => 'Manual',
            'timestamp' => null, 'fullName' => ' Kasun   Perera ', 'gender' => 'Male', 'phone' => '077 123 4567', 'whatsapp' => null,
            'nic' => '199812345678', 'email' => 'Kasun@Example.test', 'country' => 'Srilanka', 'admissionNumber' => '1234',
            'olYear' => '2014', 'alYear' => '2017',
        ], $overrides));
    }

    #[Test]
    public function cleans_a_typical_row(): void
    {
        $c = $this->cleaner->clean($this->row());

        $this->assertSame('M-010', (string) $c->number);
        $this->assertSame('Kasun Perera', $c->fullName);
        $this->assertSame('kasun@example.test', $c->email);
        $this->assertSame('0771234567', $c->phone);
        $this->assertSame('Sri Lanka', $c->profile['country']);
        $this->assertSame('paper', $c->profile['joined_via']);
        $this->assertSame('manual', $c->profile['fee_2024']);
        $this->assertSame(2017, $c->batch->key());
        $this->assertSame([], $c->issues);
    }

    /** @return array<string, list<mixed>> */
    public static function understands_the_ways_sri_lanka_was_typed_cases(): array
    {
        return ['Sri Lanka' => ['Sri Lanka'], 'Srilanka' => ['Srilanka'], 'Sri lankan' => ['Sri lankan'], 'lower case' => ['sri lanka'], 'Sinhala' => ['ශ්‍රී ලංකාව']];
    }

    #[Test]
    #[DataProvider('understands_the_ways_sri_lanka_was_typed_cases')]
    public function understands_the_ways_sri_lanka_was_typed(string $typed): void
    {
        $this->assertSame('Sri Lanka', $this->cleaner->clean($this->row(['country' => $typed]))->profile['country']);
    }

    /** @return array<string, list<mixed>> */
    public static function reads_the_batch_years_the_way_people_typed_them_cases(): array
    {
        return [
            'normal' => ['2014', '2017', 2017, null],
            'A/L only' => ['N/A', '1994', 1994, null],
            'O/L only' => ['2005', '', 2008, null],
            'both in one cell' => ['1997/2000', null, 2000, null],
            'swapped' => ['2006', '2003', 2006, 'swapped'],
            'too far apart' => ['2000', '2013', 2013, 'do not fit'],
            'missing' => ['No', 'No', null, 'no batch year'],
        ];
    }

    #[Test]
    #[DataProvider('reads_the_batch_years_the_way_people_typed_them_cases')]
    public function reads_the_batch_years_the_way_people_typed_them(?string $ol, ?string $al, ?int $key, ?string $issue): void
    {
        $c = $this->cleaner->clean($this->row(['olYear' => $ol, 'alYear' => $al]));

        $this->assertSame($key, $c->batch?->key());
        $issue === null ? expect($c->issues)->toBe([]) : expect(implode(' ', $c->issues))->toContain($issue);
    }

    #[Test]
    public function leaves_bad_contact_details_empty_and_says_so(): void
    {
        $c = $this->cleaner->clean($this->row(['phone' => '12345', 'email' => 'not-an-email', 'nic' => '123']));

        $this->assertNull($c->phone);
        $this->assertNull($c->email);
        $this->assertNull($c->nic);
        $this->assertCount(3, $c->issues);
    }

    #[Test]
    public function keeps_old_style_nics_and_normalises_them(): void
    {
        $this->assertSame('981234567V', $this->cleaner->clean($this->row(['nic' => '981234567v']))->nic);
    }

    #[Test]
    public function drops_a_v_or_x_typed_after_a_new_12_digit_nic(): void
    {
        $c = $this->cleaner->clean($this->row(['nic' => '199812345678V']));

        $this->assertSame('199812345678', $c->nic);
        $this->assertSame([], $c->issues);
    }

    #[Test]
    public function does_not_guess_at_nics_with_a_digit_missing(): void
    {
        $this->assertNull($this->cleaner->clean($this->row(['nic' => '98123456V']))->nic);
        $this->assertNull($this->cleaner->clean($this->row(['nic' => '981234567']))->nic);
    }

    #[Test]
    public function reads_categories(): void
    {
        $this->assertSame(MembershipCategory::Honorary, $this->cleaner->clean($this->row(['category' => 'Honorary']))->category);
        $this->assertSame(MembershipCategory::Annual, $this->cleaner->clean($this->row(['category' => '']))->category);
    }

    #[Test]
    public function skips_empty_rows(): void
    {
        $this->assertNull($this->cleaner->clean($this->row(['fullName' => '', 'membershipNumber' => ''])));
    }
}
