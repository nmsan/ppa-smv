<?php

declare(strict_types=1);

namespace App\Accounts\IO\Commands;

use App\Accounts\UseCases\DraftImportMappingInteractor;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\DraftMappingRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * php artisan accounts:draft-import bank-details.csv --by=treasurer@example.org --from=2025-02-01
 * php artisan accounts:draft-import event-04.csv --cash-book --prefix=E04 --by=...
 * (the same as "Draft a mapping" on Accounts → Bring in the spreadsheet)
 */
class DraftImportMapping extends Command
{
    protected $signature = 'accounts:draft-import {sheet : The Bank Details tab, or an event cash book, exported as CSV or .xlsx}
        {--by= : The email of the treasurer doing it}
        {--cash-book : The file is an event\'s double-column cash book}
        {--from= : Leave out lines before this date (Y-m-d)}
        {--account= : The money account for its lines (bank, or a cash account for a cash book)}
        {--prefix= : For a cash book, what its refs start with, such as E04}
        {--out= : Where to write the mapping (default: beside the sheet)}';

    protected $description = 'Draw a first mapping file from an exported tab of the spreadsheet, for the treasurer to check';

    public function handle(DraftImportMappingInteractor $draft): int
    {
        $user = User::query()->where('email', (string) $this->option('by'))->first();
        $path = (string) $this->argument('sheet');
        if ($user === null || ! is_file($path)) {
            $this->error($user === null ? 'Give --by, the email of the treasurer doing it.' : "There is no file at {$path}.");

            return self::FAILURE;
        }
        try {
            $file = $draft->execute($user, DraftMappingRequest::validateAndCreate([
                'sheet' => new UploadedFile($path, basename($path), null, null, true),
                'layout' => $this->option('cash-book') ? DraftMappingRequest::CASH_BOOK : DraftMappingRequest::BANK_DETAILS,
                'from' => $this->option('from'), 'account' => $this->option('account'), 'prefix' => $this->option('prefix'),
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
        $out = (string) ($this->option('out') ?: dirname($path).'/'.$file->filename);
        file_put_contents($out, $file->contents);
        $this->info('Wrote '.(substr_count($file->contents, "\n") - 1)." lines to {$out}. Check every line before bringing it in.");

        return self::SUCCESS;
    }
}
