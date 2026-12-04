<?php

declare(strict_types=1);

namespace App\Fundraising\IO\Commands;

use App\Foundation\Entities\Money;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\Entities\SupporterKind;
use App\Membership\Entities\Models\Member;
use App\Website\Entities\Models\ContentEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Moves the old "Main sponsors" and "Best donors" lists (one row per name, one
 * amount) into supporter accounts. Runs once per list.
 *
 * - A sponsor row naming two events with one amount cannot be split honestly,
 *   so it is recorded under a "(combined)" event.
 * - A donor is linked to a member only when exactly one member has the same
 *   name and the same batch year. Anything less certain is left for the
 *   treasurer to link by membership number.
 */
class ImportSupporterLists extends Command
{
    public const NOTES = [
        'sponsors' => 'Imported from the old Main sponsors list',
        'donors' => 'Imported from the old Best donors list',
    ];

    protected $signature = 'supporters:import-lists';

    protected $description = 'Move the old Main sponsors and Best donors lists into supporter accounts';

    public function handle(): int
    {
        foreach (['sponsors' => ContributionType::Sponsorship, 'donors' => ContributionType::Donation] as $list => $type) {
            if (Contribution::query()->where('note', self::NOTES[$list])->exists()) {
                $this->line("{$list}: already imported, nothing to do");

                continue;
            }

            $entry = ContentEntry::query()->where('type', $list)->first();
            $path = resource_path("content/{$list}.json");
            $rows = ($entry?->data ?? (File::exists($path) ? json_decode(File::get($path), true) : []))['rows'] ?? [];

            $made = ['supporters' => 0, 'events' => 0, 'contributions' => 0, 'linked' => 0];
            DB::transaction(function () use ($rows, $type, $list, &$made, $entry) {
                foreach ($rows as $row) {
                    $cents = $this->cents((string) ($row['amount'] ?? ''));
                    $name = trim((string) ($row['name'] ?? ''));
                    if ($cents === null || $name === '') {
                        $this->warn("{$list}: skipped \"{$name}\": amount \"{$row['amount']}\" not understood");

                        continue;
                    }

                    $supporter = Supporter::query()->named($name)->first();
                    if (! $supporter) {
                        $supporter = $type === ContributionType::Donation
                            ? $this->newDonor($name, $row['note'] ?? null, $made)
                            : Supporter::open($name, SupporterKind::Business);
                        $supporter->save();
                        $made['supporters']++;
                    }

                    $event = $type === ContributionType::Sponsorship ? $this->eventFor($row['note'] ?? null, $made) : null;

                    Contribution::record($supporter, $type, $event, Money::fromCents($cents), null, null, self::NOTES[$list], null)->save();
                    $made['contributions']++;
                }

                // The public page now reads from the accounts; the old list is no longer edited.
                $entry?->delete();
            });

            $this->info("{$list}: {$made['contributions']} contributions for {$made['supporters']} supporters"
                .($type === ContributionType::Sponsorship ? " across {$made['events']} events" : ", {$made['linked']} linked to members"));
        }

        return self::SUCCESS;
    }

    private function newDonor(string $name, ?string $note, array &$made): Supporter
    {
        $year = $note && preg_match('/(19|20)\d{2}/', $note, $m) ? (int) $m[0] : null;
        $member = null;

        if ($year) {
            $matches = Member::query()->where('batch_key', $year)->get()
                ->filter(fn ($member) => $this->sameName($member->full_name, $name));
            if ($matches->count() === 1 && ! Supporter::query()->where('member_id', $matches->first()->id)->exists()) {
                $member = $matches->first();
                $made['linked']++;
            }
        }

        return Supporter::open($name, SupporterKind::Individual, ['public_note' => $note && trim($note) !== '-' ? trim($note) : null], $member);
    }

    private function eventFor(?string $note, array &$made): ?FundraisingEvent
    {
        $names = array_values(array_filter(array_map('trim', explode('/', (string) $note))));
        if ($names === []) {
            return null;
        }
        $eventName = count($names) > 1 ? implode(' + ', $names).' (combined)' : $names[0];
        $event = FundraisingEvent::called($eventName);
        if ($event->wasRecentlyCreated) {
            $made['events']++;
        }

        return $event;
    }

    /** "Mr. Mangala  Alahakoon" and "mangala alahakoon" are the same name. */
    private function sameName(string $a, string $b): bool
    {
        $clean = fn (string $n) => trim(preg_replace('/\s+/', ' ', preg_replace('/^(mr|mrs|ms|miss|dr|eng|rev)\.?\s+/i', '', mb_strtolower(str_replace('.', ' ', $n)))));

        return $clean($a) === $clean($b);
    }

    private function cents(string $text): ?int
    {
        if (preg_match('/x/i', $text) || ! preg_match('/\d[\d,]*(\.\d{1,2})?/', $text, $m)) {
            return null;
        }

        return (int) round(((float) str_replace(',', '', $m[0])) * 100);
    }
}
