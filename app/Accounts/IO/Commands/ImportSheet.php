<?php

declare(strict_types=1);

namespace App\Accounts\IO\Commands;

use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\ImportSheetInteractor;
use App\Accounts\UseCases\Requests\ImportSheetRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * php artisan accounts:import-sheet mapping.csv --events=events.csv --by=treasurer@example.org          (a dry run)
 * php artisan accounts:import-sheet mapping.csv --events=events.csv --by=treasurer@example.org --write  (brings it in)
 */
class ImportSheet extends Command
{
    protected $signature = 'accounts:import-sheet {mapping : The checked mapping file}
        {--events= : A file of events to create as held (name, held_on, venue)}
        {--by= : The email of the treasurer bringing it in}
        {--write : Bring it in; without this it is a dry run that changes nothing}';

    protected $description = 'Bring the checked mapping file into the books (a dry run unless --write)';

    public function handle(ImportSheetInteractor $import): int
    {
        $user = User::query()->where('email', (string) $this->option('by'))->first();
        if ($user === null) {
            $this->error('Give --by, the email of the treasurer bringing it in.');

            return self::FAILURE;
        }
        $file = fn (?string $path) => $path === null || $path === '' ? null : new UploadedFile($path, basename($path), null, null, true);
        try {
            $result = $import->execute($user, ImportSheetRequest::validateAndCreate([
                'mapping' => $file((string) $this->argument('mapping')), 'events' => $file($this->option('events')), 'dry_run' => ! $this->option('write'),
            ]));
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                $this->error(implode(' ', $messages));
            }

            return self::FAILURE;
        } catch (AccountsException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $result->ok()) {
            foreach ($result->errors as $error) {
                $this->error($error);
            }
            $this->warn('Nothing was brought in.');

            return self::FAILURE;
        }
        $rs = fn (int $cents) => Money::fromCents($cents)->format();
        foreach ($result->eventsCreated as $event) {
            $this->line("Event: {$event} (held)");
        }
        $this->table(['Ref', 'No.', 'Date', 'Kind', 'Description', 'Rs.'], array_map(fn (array $e) => [$e['ref'], $e['number'], $e['date'], $e['kind'], $e['description'], $rs($e['banked_cents'])], $result->entries));
        $this->table(['Account', 'Debit', 'Credit'], array_map(fn (array $r) => [$r['name'], $rs($r['debit_cents']), $rs($r['credit_cents'])], $result->trialBalance));
        $this->table(["Balance at {$result->asOf}", 'Rs.'], array_map(fn (array $b) => [$b['name'], $rs($b['cents'])], $result->balances));
        $this->info($result->dryRun
            ? 'Dry run: nothing was kept. Agree the balances to the bank statement, then run again with --write.'
            : 'Brought in '.count($result->entries).' entries. The finance reviewer signs the import off on Accounts → Bring in the spreadsheet.');

        return self::SUCCESS;
    }
}
