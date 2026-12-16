<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

class BackupSystemSnapshot extends Command
{
    protected $signature = 'caps:backup {--target= : Optional absolute output directory for the snapshot}';

    protected $description = 'Create a coordinated backup snapshot of the database and private storage files with SHA-256 manifest.';

    public function handle(): int
    {
        $timestamp = now('Asia/Jakarta')->format('Ymd_His');
        $baseDir = $this->option('target')
            ? rtrim((string) $this->option('target'), '\\/')
            : storage_path("app/backups/snapshot_{$timestamp}");

        File::ensureDirectoryExists($baseDir);

        $connection = (string) config('database.default');
        $dbConfig = (array) config("database.connections.{$connection}", []);
        $dbArtifact = null;

        if ($connection === 'sqlite') {
            $sqlitePath = (string) ($dbConfig['database'] ?? '');
            if ($sqlitePath !== '' && $sqlitePath !== ':memory:' && is_file($sqlitePath)) {
                $dest = $baseDir.DIRECTORY_SEPARATOR.'database.sqlite';
                File::copy($sqlitePath, $dest);
                $dbArtifact = ['file' => 'database.sqlite', 'sha256' => hash_file('sha256', $dest), 'bytes' => filesize($dest)];
            } else {
                $dbArtifact = ['file' => null, 'note' => 'In-memory SQLite connection (no physical file to copy).'];
            }
        } elseif (in_array($connection, ['mysql', 'mariadb'], true)) {
            $dest = $baseDir.DIRECTORY_SEPARATOR.'database.sql';
            $args = [
                'mysqldump',
                '--single-transaction',
                '--routines',
                '--triggers',
                '--host='.(string) ($dbConfig['host'] ?? '127.0.0.1'),
                '--port='.(string) ($dbConfig['port'] ?? 3306),
                '--user='.(string) ($dbConfig['username'] ?? 'root'),
                (string) ($dbConfig['database'] ?? ''),
            ];
            $env = [];
            if (! empty($dbConfig['password'])) {
                $env['MYSQL_PWD'] = (string) $dbConfig['password'];
            }
            $process = new Process($args, null, $env, null, 120);
            $process->run();
            if (! $process->isSuccessful()) {
                $this->error('Database dump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));

                return self::FAILURE;
            }
            File::put($dest, $process->getOutput());
            $dbArtifact = ['file' => 'database.sql', 'sha256' => hash_file('sha256', $dest), 'bytes' => filesize($dest)];
        }

        // Copy private storage (payment proofs, SPJ documents, uploaded scans)
        $privateSrc = storage_path('app/private');
        $privateDest = $baseDir.DIRECTORY_SEPARATOR.'private';
        $privateFiles = [];
        if (is_dir($privateSrc)) {
            File::ensureDirectoryExists($privateDest);
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($privateSrc, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $rel = ltrim(str_replace($privateSrc, '', $file->getPathname()), '\\/');
                $targetFile = $privateDest.DIRECTORY_SEPARATOR.$rel;
                File::ensureDirectoryExists(dirname($targetFile));
                File::copy($file->getPathname(), $targetFile);
                $privateFiles[] = [
                    'path' => str_replace('\\', '/', $rel),
                    'sha256' => hash_file('sha256', $targetFile),
                    'bytes' => filesize($targetFile),
                ];
            }
        }

        $manifest = [
            'created_at_wib' => now('Asia/Jakarta')->toIso8601String(),
            'connection' => $connection,
            'database' => $dbArtifact,
            'private_file_count' => count($privateFiles),
            'private_files' => $privateFiles,
        ];
        File::put($baseDir.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->info("Snapshot backup selesai: {$baseDir} (".count($privateFiles).' berkas privat).');

        return self::SUCCESS;
    }
}
