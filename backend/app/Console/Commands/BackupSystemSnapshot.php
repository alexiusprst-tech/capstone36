<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

class BackupSystemSnapshot extends Command
{
    protected $signature = 'caps:backup {--target= : Optional absolute output directory for the snapshot} {--keep=14 : Retention days for automatic snapshots in storage/app/backups (0 to disable)}';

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
            $binary = 'mysqldump';
            if (DIRECTORY_SEPARATOR === '\\' && is_file('C:\\xampp\\mysql\\bin\\mysqldump.exe')) {
                $binary = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
            }
            $args = [
                $binary,
                '--single-transaction',
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                '--result-file='.$dest,
                '--host='.(string) ($dbConfig['host'] ?? '127.0.0.1'),
                '--port='.(string) ($dbConfig['port'] ?? 3306),
                '--user='.(string) ($dbConfig['username'] ?? 'root'),
                (string) ($dbConfig['database'] ?? ''),
            ];
            $env = [];
            if (! empty($dbConfig['password'])) {
                $env['MYSQL_PWD'] = (string) $dbConfig['password'];
            }
            $process = new Process($args, null, $env, null, 180);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($dest)) {
                $this->error('Database dump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));

                return self::FAILURE;
            }
            $dbArtifact = ['file' => 'database.sql', 'sha256' => hash_file('sha256', $dest), 'bytes' => filesize($dest)];
        } elseif ($connection === 'pgsql') {
            $dest = $baseDir.DIRECTORY_SEPARATOR.'database.sql';
            $args = [
                'pg_dump',
                '--no-owner',
                '--no-privileges',
                '--format=plain',
                '--file='.$dest,
                '--host='.(string) ($dbConfig['host'] ?? '127.0.0.1'),
                '--port='.(string) ($dbConfig['port'] ?? 5432),
                '--username='.(string) ($dbConfig['username'] ?? 'postgres'),
                (string) ($dbConfig['database'] ?? 'postgres'),
            ];
            $env = [];
            if (! empty($dbConfig['password'])) {
                $env['PGPASSWORD'] = (string) $dbConfig['password'];
            }
            if (! empty($dbConfig['sslmode'])) {
                $env['PGSSLMODE'] = (string) $dbConfig['sslmode'];
            }
            $process = new Process($args, null, $env, null, 180);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($dest)) {
                $this->error('PostgreSQL dump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));

                return self::FAILURE;
            }
            $dbArtifact = ['file' => 'database.sql', 'sha256' => hash_file('sha256', $dest), 'bytes' => filesize($dest)];
        }

        // Copy all non-public operational storage trees (private uploads/SPJ/proofs, generated docs, master templates)
        $storageTrees = [
            'private' => storage_path('app/private'),
            'generated_docs' => storage_path('app/generated_docs'),
            'templates' => storage_path('app/templates'),
        ];
        $privateFiles = [];

        foreach ($storageTrees as $prefix => $srcDir) {
            if (! is_dir($srcDir)) {
                continue;
            }
            $destDir = $baseDir.DIRECTORY_SEPARATOR.$prefix;
            File::ensureDirectoryExists($destDir);
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($srcDir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $rel = ltrim(str_replace($srcDir, '', $file->getPathname()), '\\/');
                $targetFile = $destDir.DIRECTORY_SEPARATOR.$rel;
                File::ensureDirectoryExists(dirname($targetFile));
                File::copy($file->getPathname(), $targetFile);
                $privateFiles[] = [
                    'path' => $prefix.'/'.str_replace('\\', '/', $rel),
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

        $keepDays = (int) $this->option('keep');
        if (! $this->option('target') && $keepDays > 0) {
            $this->pruneExpiredSnapshots(dirname($baseDir), basename($baseDir), $keepDays);
        }
        if ($keepDays > 0) {
            $this->pruneExpiredPdfCaches($keepDays);
        }

        $this->info("Snapshot backup selesai: {$baseDir} (".count($privateFiles).' berkas privat).');

        return self::SUCCESS;
    }

    private function pruneExpiredSnapshots(string $backupsRoot, string $currentFolder, int $keepDays): void
    {
        if (! is_dir($backupsRoot)) {
            return;
        }
        $cutoff = now('Asia/Jakarta')->subDays($keepDays)->getTimestamp();
        foreach (File::directories($backupsRoot) as $dir) {
            $name = basename($dir);
            if ($name === $currentFolder || ! preg_match('/^(?:snapshot_)?\d{8}_\d{6}$/', $name)) {
                continue;
            }
            if (@filemtime($dir) !== false && filemtime($dir) < $cutoff) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function pruneExpiredPdfCaches(int $keepDays): void
    {
        $cutoff = now('Asia/Jakarta')->subDays($keepDays)->getTimestamp();
        foreach ([storage_path('framework/cache/spj-pdf'), storage_path('framework/cache/invoice-pdf')] as $cacheDir) {
            if (! is_dir($cacheDir)) {
                continue;
            }
            foreach (File::allFiles($cacheDir) as $file) {
                if (@filemtime($file->getPathname()) !== false && filemtime($file->getPathname()) < $cutoff) {
                    @unlink($file->getPathname());
                }
            }
        }
    }
}
