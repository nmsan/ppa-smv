<?php

declare(strict_types=1);

namespace App\Foundation\IO\Commands;

use App\IAM\Entities\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies the data from an SQLite database (the one used while building the
 * site) into this app's database, normally MySQL on the live server.
 *
 *   php artisan migrate --force
 *   php artisan db:import-sqlite /home/deploy/ppa-live.sqlite
 *
 * The target must already be migrated. Every table that is copied is emptied
 * first. Sessions, cache, queued jobs and password reset tokens are not copied.
 * Development logins (emails ending in .test) are left out unless
 * --keep-test-accounts is given; anything they owned keeps its data, with the
 * link to the account removed.
 *
 * Use the same APP_KEY as the site the SQLite file came from: NICs are encrypted with it.
 */
class ImportSqliteDatabase extends Command
{
    protected $signature = 'db:import-sqlite
        {path : The SQLite database file to copy from}
        {--keep-test-accounts : Also copy accounts whose email ends in .test}
        {--force : Do not ask before replacing data that is already there}';

    protected $description = 'Copy all data from an SQLite file into the app database (for going live)';

    /** Not worth moving: rebuilt by the app, or only valid on the old site. */
    private const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    private const CHUNK = 500;

    /**
     * Files made before 2 December 2026 store class names in polymorphic columns;
     * the app now stores the aliases from AppServiceProvider::MORPH_MAP.
     */
    private const OLD_CLASS_NAMES = [
        'App\\Models\\User' => 'user',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\MemberModel' => 'member',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\SupporterModel' => 'supporter',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\ContributionModel' => 'contribution',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\FundraisingEventModel' => 'fundraising_event',
        'App\\Models\\ContentEntry' => 'content_entry',
    ];

    private const POLYMORPHIC_COLUMNS = ['subject_type', 'causer_type', 'model_type'];

    /** Copied first, in this order; the rest follow alphabetically. */
    private const FIRST = ['users', 'roles', 'permissions', 'fundraising_events', 'members', 'supporters'];

    private function rank(string $table): int
    {
        $i = array_search($table, self::FIRST, true);

        return $i === false ? count(self::FIRST) : $i;
    }

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path)) {
            $this->error("No file at {$path}.");

            return self::FAILURE;
        }

        $target = DB::connection();
        if ($target->getDriverName() === 'sqlite' && realpath((string) $target->getConfig('database')) === realpath($path)) {
            $this->error('That file is this app\'s own database. Set DB_CONNECTION to the database to copy into.');

            return self::FAILURE;
        }

        config(['database.connections.sqlite_import_source' => [
            'driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        $source = DB::connection('sqlite_import_source');

        $tables = $this->tablesToCopy($source);
        if ($tables === []) {
            $this->error('No tables to copy. Check that this app is migrated (php artisan migrate --force).');

            return self::FAILURE;
        }

        $skippedUsers = $this->option('keep-test-accounts') || ! in_array('users', $tables, true)
            ? []
            : $source->table('users')->where('email', 'like', '%.test')->pluck('id')->all();

        $this->line("Copying from <options=bold>{$path}</> into the <options=bold>{$target->getDatabaseName()}</> database ({$target->getDriverName()}).");
        if ($skippedUsers !== []) {
            $this->line(count($skippedUsers).' development login(s) ending in .test are left out (use --keep-test-accounts to copy them).');
        }

        if ($this->targetHasData($target) && ! $this->option('force')
            && ! $this->confirm('The target already has accounts or members. Replace ALL its data with the SQLite data?')) {
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        $rows = [];
        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $table) {
                $rows[] = [$table, ...$this->copyTable($source, $target, $table, $skippedUsers)];
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        Artisan::call('permission:cache-reset');

        $this->newLine();
        $this->table(['Table', 'In SQLite', 'Copied'], $rows);

        $mismatched = array_filter($rows, fn ($r) => $r[0] !== 'users' && $r[0] !== 'model_has_roles' && $r[0] !== 'model_has_permissions' && $r[1] !== $r[2]);
        if ($mismatched !== []) {
            $this->error('Some tables did not copy completely: '.implode(', ', array_column($mismatched, 0)).'.');

            return self::FAILURE;
        }

        $this->info('Done. Next: give your own account the super admin role with php artisan user:grant-role <email> super-admin');

        return self::SUCCESS;
    }

    /** @return list<string> tables in both databases, minus the ones not worth moving */
    private function tablesToCopy(ConnectionInterface $source): array
    {
        $names = array_map(
            fn ($t) => $t->name,
            $source->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"),
        );

        // Parents before the tables that point at them, in case foreign key checks stay on.
        usort($names, fn ($a, $b) => [$this->rank($a), $a] <=> [$this->rank($b), $b]);

        return array_values(array_filter($names, function (string $name) {
            if (in_array($name, self::SKIP, true)) {
                return false;
            }
            if (! Schema::hasTable($name)) {
                $this->warn("Skipping {$name}: the table does not exist here. Run php artisan migrate --force first.");

                return false;
            }

            return true;
        }));
    }

    private function targetHasData(ConnectionInterface $target): bool
    {
        return collect(['users', 'members'])->contains(fn ($t) => Schema::hasTable($t) && $target->table($t)->exists());
    }

    /**
     * @param  list<int>  $skippedUsers
     * @return array{int, int} rows in the source, rows written
     */
    private function copyTable(ConnectionInterface $source, ConnectionInterface $target, string $table, array $skippedUsers): array
    {
        $columns = array_values(array_intersect(Schema::connection('sqlite_import_source')->getColumnListing($table), Schema::getColumnListing($table)));
        $userColumns = $this->columnsReferencingUsers($source, $table);
        $userType = (new User)->getMorphClass();

        $target->table($table)->truncate();

        $total = 0;
        $written = 0;
        $batch = [];
        foreach ($source->table($table)->select($columns)->orderByRaw('rowid')->cursor() as $row) {
            $total++;
            $row = (array) $row;

            foreach (self::POLYMORPHIC_COLUMNS as $column) {
                if (isset($row[$column], self::OLD_CLASS_NAMES[$row[$column]])) {
                    $row[$column] = self::OLD_CLASS_NAMES[$row[$column]];
                }
            }

            if ($skippedUsers !== []) {
                if ($table === 'users' && in_array($row['id'], $skippedUsers)) {
                    continue;
                }
                if (in_array($table, ['model_has_roles', 'model_has_permissions'], true)
                    && $row['model_type'] === $userType && in_array($row['model_id'], $skippedUsers)) {
                    continue;
                }
                foreach ($userColumns as $column) {
                    if (in_array($row[$column], $skippedUsers)) {
                        $row[$column] = null;
                    }
                }
                if ($table === 'activity_log' && ($row['causer_type'] ?? null) === $userType && in_array($row['causer_id'], $skippedUsers)) {
                    $row['causer_id'] = null;
                    $row['causer_type'] = null;
                }
            }

            $batch[] = $row;
            if (count($batch) === self::CHUNK) {
                $target->table($table)->insert($batch);
                $written += count($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $target->table($table)->insert($batch);
            $written += count($batch);
        }

        return [$total, $written];
    }

    /** @return list<string> columns of $table with a foreign key to users.id */
    private function columnsReferencingUsers(ConnectionInterface $source, string $table): array
    {
        return array_values(array_map(
            fn ($fk) => $fk->from,
            array_filter($source->select("select * from pragma_foreign_key_list('{$table}')"), fn ($fk) => $fk->table === 'users'),
        ));
    }
}
