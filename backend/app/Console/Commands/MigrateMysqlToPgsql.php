<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigrateMysqlToPgsql extends Command
{
    protected $signature = 'caps:migrate-mysql-to-pgsql
        {--source=mysql : Source Laravel DB connection name}
        {--target=pgsql : Target Laravel DB connection name}
        {--dry-run : Only compare table row counts without writing to target}';

    protected $description = 'Copy operational data from MySQL to PostgreSQL (Supabase), preserving IDs and resetting sequences.';

    /** @var list<string> */
    private array $skipTables = [
        'migrations',
        'cache',
        'cache_locks',
        'sessions',
        'jobs',
        'job_batches',
        'failed_jobs',
        'personal_access_tokens',
        'password_reset_tokens',
    ];

    public function handle(): int
    {
        $sourceName = (string) $this->option('source');
        $targetName = (string) $this->option('target');
        $dryRun = (bool) $this->option('dry-run');

        $source = DB::connection($sourceName);
        $target = DB::connection($targetName);

        if ($target->getDriverName() !== 'pgsql') {
            $this->error("Target connection [{$targetName}] must use the pgsql driver (got: {$target->getDriverName()}).");

            return self::FAILURE;
        }

        $targetTables = collect($target->select(
            "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"
        ))
            ->pluck('tablename')
            ->reject(fn (string $table) => in_array($table, $this->skipTables, true))
            ->values()
            ->all();

        $tablesToCopy = array_values(array_filter(
            $targetTables,
            fn (string $table) => Schema::connection($sourceName)->hasTable($table)
        ));

        if ($tablesToCopy === []) {
            $this->warn('No matching tables found between source and target. Run `php artisan migrate --database=pgsql --force` first.');

            return self::FAILURE;
        }

        $this->info('Found '.count($tablesToCopy)." matching tables ({$sourceName} -> {$targetName}).");

        if ($dryRun) {
            $rows = [];
            foreach ($tablesToCopy as $table) {
                $rows[] = [$table, $source->table($table)->count(), $target->table($table)->count()];
            }
            $this->table(['Table', 'MySQL Rows', 'PostgreSQL Rows'], $rows);

            return self::SUCCESS;
        }

        $columnTypes = $this->loadPostgresColumnTypes($target);

        $target->beginTransaction();
        try {
            $target->statement("SET session_replication_role = 'replica'");

            $quotedList = implode(', ', array_map(fn (string $t) => '"'.$t.'"', $tablesToCopy));
            $target->statement("TRUNCATE TABLE {$quotedList} RESTART IDENTITY CASCADE");

            $summary = [];
            foreach ($tablesToCopy as $table) {
                $targetCols = array_keys($columnTypes[$table] ?? []);
                $sourceCount = $source->table($table)->count();

                if ($sourceCount === 0) {
                    $summary[] = [$table, 0, 0, 'OK'];

                    continue;
                }

                $inserted = 0;
                $orderCol = in_array('id', $targetCols, true) ? 'id' : $targetCols[0];

                $source->table($table)->orderBy($orderCol)->chunk(200, function ($chunk) use ($target, $table, $columnTypes, $targetCols, &$inserted) {
                    $batch = [];
                    foreach ($chunk as $record) {
                        $row = [];
                        foreach ((array) $record as $col => $val) {
                            if (! in_array($col, $targetCols, true)) {
                                continue;
                            }
                            $pgType = $columnTypes[$table][$col] ?? '';
                            if ($pgType === 'boolean' && $val !== null) {
                                $row[$col] = (bool) $val;
                            } else {
                                $row[$col] = $val;
                            }
                        }
                        $batch[] = $row;
                    }

                    if ($batch !== []) {
                        $target->table($table)->insert($batch);
                        $inserted += count($batch);
                    }
                });

                $summary[] = [$table, $sourceCount, $inserted, $sourceCount === $inserted ? 'OK' : 'MISMATCH'];
            }

            $target->statement("SET session_replication_role = 'origin'");
            $this->resetPostgresSequences($target, $tablesToCopy);
            $target->commit();

            $this->table(['Table', 'MySQL Rows', 'PostgreSQL Rows', 'Status'], $summary);
            $this->info('Migration completed cleanly and all PostgreSQL sequences were reset.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $target->rollBack();
            try {
                $target->statement("SET session_replication_role = 'origin'");
            } catch (\Throwable) {
                // ignore
            }
            $this->error('Data migration failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function loadPostgresColumnTypes(Connection $target): array
    {
        $rows = $target->select(
            "SELECT table_name, column_name, data_type FROM information_schema.columns WHERE table_schema = 'public'"
        );
        $map = [];
        foreach ($rows as $row) {
            $map[$row->table_name][$row->column_name] = strtolower((string) $row->data_type);
        }

        return $map;
    }

    /**
     * @param  list<string>  $tables
     */
    private function resetPostgresSequences(Connection $target, array $tables): void
    {
        foreach ($tables as $table) {
            if (! Schema::connection($target->getName())->hasColumn($table, 'id')) {
                continue;
            }
            $seqRow = $target->selectOne("SELECT pg_get_serial_sequence('public.\"{$table}\"', 'id') AS seq");
            $seq = $seqRow->seq ?? null;
            if ($seq) {
                $maxRow = $target->selectOne("SELECT COALESCE(MAX(id), 0) AS max_id FROM public.\"{$table}\"");
                $maxId = (int) ($maxRow->max_id ?? 0);
                if ($maxId > 0) {
                    $target->statement('SELECT setval(?, ?, true)', [$seq, $maxId]);
                } else {
                    $target->statement('SELECT setval(?, 1, false)', [$seq]);
                }
            }
        }
    }
}
