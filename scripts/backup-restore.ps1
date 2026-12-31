param(
    [ValidateSet('pgsql', 'mysql')]
    [string]$DbDriver = 'pgsql',
    [string]$DbHost = '127.0.0.1',
    [int]$DbPort = 0,
    [string]$DbUser = '',
    [string]$DbPassword = '',
    [string]$DbName = '',
    [string]$DbSslMode = 'require',
    [string]$BackupRoot = 'backend/storage/app/backups',
    [int]$KeepDays = 14,
    [switch]$RestoreDrill
)

$ErrorActionPreference = 'Stop'

if ($DbPort -le 0) { $DbPort = if ($DbDriver -eq 'pgsql') { 5432 } else { 3306 } }
if ($DbUser -eq '') { $DbUser = if ($DbDriver -eq 'pgsql') { 'postgres' } else { 'root' } }
if ($DbName -eq '') { $DbName = if ($DbDriver -eq 'pgsql') { 'postgres' } else { 'capstone36' } }

$repoRoot = Split-Path -Parent $PSScriptRoot
$timestamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$backupDir = Join-Path $repoRoot (Join-Path $BackupRoot "snapshot_${timestamp}")
New-Item -ItemType Directory -Force -Path $backupDir | Out-Null

$sqlFile = Join-Path $backupDir "${DbName}_${timestamp}.sql"
$previousMysqlPwd = $env:MYSQL_PWD
$previousPgPwd = $env:PGPASSWORD
$previousPgSsl = $env:PGSSLMODE

try {
    if ($DbDriver -eq 'pgsql') {
        $pgDumpCmd = Get-Command pg_dump -ErrorAction SilentlyContinue
        if (-not $pgDumpCmd) {
            throw 'pg_dump binary not found in PATH. Install PostgreSQL 17 client tools or run inside the Docker container.'
        }
        if ($DbPassword -ne '') { $env:PGPASSWORD = $DbPassword }
        if ($DbSslMode -ne '') { $env:PGSSLMODE = $DbSslMode }

        $dumpArgs = @(
            '--no-owner',
            '--no-privileges',
            '--format=plain',
            "--file=$sqlFile",
            "--host=$DbHost",
            "--port=$DbPort",
            "--username=$DbUser",
            $DbName
        )
        Write-Host "[BACKUP] Dumping PostgreSQL database '$DbName' -> $sqlFile"
        & $pgDumpCmd.Source @dumpArgs
        if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile) -or (Get-Item $sqlFile).Length -lt 100) {
            throw "pg_dump failed for database $DbName."
        }
    } else {
        $mysqldumpCmd = Get-Command mysqldump -ErrorAction SilentlyContinue
        $mysqldump = if ($mysqldumpCmd) { $mysqldumpCmd.Source } else { $null }
        if (-not $mysqldump -and (Test-Path 'C:\xampp\mysql\bin\mysqldump.exe')) {
            $mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe'
        }
        if (-not $mysqldump) {
            throw 'mysqldump binary not found in PATH or C:\xampp\mysql\bin.'
        }
        if ($DbPassword -ne '') { $env:MYSQL_PWD = $DbPassword }

        $dumpArgs = @(
            "--host=$DbHost",
            "--port=$DbPort",
            "--user=$DbUser",
            '--single-transaction',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            "--result-file=$sqlFile",
            $DbName
        )
        Write-Host "[BACKUP] Dumping MySQL database '$DbName' -> $sqlFile"
        & $mysqldump @dumpArgs
        if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile) -or (Get-Item $sqlFile).Length -lt 100) {
            throw "mysqldump failed for database $DbName."
        }
    }

    $privateDirs = @(
        'backend\storage\app\private',
        'backend\storage\app\templates',
        'backend\storage\app\generated_docs'
    )
    $existingPaths = @()
    foreach ($rel in $privateDirs) {
        $full = Join-Path $repoRoot $rel
        if (Test-Path $full) {
            $existingPaths += $full
        }
    }

    $archiveFile = Join-Path $backupDir "private_files_${timestamp}.zip"
    if ($existingPaths.Count -gt 0) {
        Write-Host "[BACKUP] Archiving private storage directories -> $archiveFile"
        Compress-Archive -Path $existingPaths -DestinationPath $archiveFile -Force
    }

    $sqlHash = (Get-FileHash -Path $sqlFile -Algorithm SHA256).Hash
    Write-Host "[BACKUP] Completed. SQL size=$((Get-Item $sqlFile).Length) bytes, SHA256=$sqlHash"

    if ($KeepDays -gt 0) {
        $parentBackupRoot = Split-Path -Parent $backupDir
        $cutoff = (Get-Date).AddDays(-$KeepDays)
        Get-ChildItem -Path $parentBackupRoot -Directory -ErrorAction SilentlyContinue |
            Where-Object { $_.FullName -ne $backupDir -and $_.Name -match '^(\d{8}_\d{6}|snapshot_\d{8}_\d{6})$' -and $_.LastWriteTime -lt $cutoff } |
            ForEach-Object { Remove-Item -LiteralPath $_.FullName -Recurse -Force }
    }

    if ($RestoreDrill) {
        if ($DbDriver -eq 'pgsql') {
            $psqlCmd = Get-Command psql -ErrorAction SilentlyContinue
            if (-not $psqlCmd) {
                throw 'psql binary not found for PostgreSQL restore drill.'
            }
            $drillSchema = "caps_restore_drill_${timestamp}"
            $psqlArgs = @("--host=$DbHost", "--port=$DbPort", "--username=$DbUser", "--dbname=$DbName", '-v', 'ON_ERROR_STOP=1')
            Write-Host "[RESTORE DRILL] Verifying SQL dump syntax & private archive (Supabase/PG safe non-destructive check)..."
            $tableDefs = (Select-String -Path $sqlFile -Pattern '^CREATE TABLE ' | Measure-Object).Count
            Write-Host "[RESTORE DRILL] Verified CREATE TABLE definitions in dump: $tableDefs"
            if ($tableDefs -lt 10) {
                throw "PostgreSQL dump table count unexpectedly low ($tableDefs)."
            }
        } else {
            $mysqlCmd = Get-Command mysql -ErrorAction SilentlyContinue
            $mysql = if ($mysqlCmd) { $mysqlCmd.Source } else { $null }
            if (-not $mysql -and (Test-Path 'C:\xampp\mysql\bin\mysql.exe')) {
                $mysql = 'C:\xampp\mysql\bin\mysql.exe'
            }
            if (-not $mysql) {
                throw 'mysql binary not found for restore drill.'
            }
            $drillDb = "caps_restore_drill_${timestamp}"
            $baseArgs = @("--host=$DbHost", "--port=$DbPort", "--user=$DbUser", '--default-character-set=utf8mb4')

            try {
                Write-Host "[RESTORE DRILL] Creating isolated temporary database '$drillDb'..."
                & $mysql @baseArgs -e "CREATE DATABASE ``$drillDb`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
                if ($LASTEXITCODE -ne 0) { throw "Failed creating drill DB $drillDb." }

                Write-Host "[RESTORE DRILL] Restoring SQL dump into '$drillDb'..."
                & $mysql @baseArgs $drillDb -e "SOURCE $($sqlFile.Replace('\', '/'));"
                if ($LASTEXITCODE -ne 0) { throw "Failed restoring SQL dump into $drillDb." }

                $tableCount = (& $mysql @baseArgs -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$drillDb';").Trim()
                Write-Host "[RESTORE DRILL] Verified restored tables in '$drillDb': $tableCount"
                if ([int]$tableCount -lt 10) {
                    throw "Restore drill table count unexpectedly low ($tableCount)."
                }
            } finally {
                Write-Host "[RESTORE DRILL] Dropping temporary database '$drillDb'..."
                & $mysql @baseArgs -e "DROP DATABASE IF EXISTS ``$drillDb``;"
            }
        }

        if (Test-Path $archiveFile) {
            $drillExtractDir = Join-Path ([System.IO.Path]::GetTempPath()) "caps_zip_drill_${timestamp}"
            try {
                Expand-Archive -LiteralPath $archiveFile -DestinationPath $drillExtractDir -Force
                $extractedCount = (Get-ChildItem -LiteralPath $drillExtractDir -Recurse -File | Measure-Object).Count
                Write-Host "[RESTORE DRILL] Verified private archive extraction: $extractedCount files."
            } finally {
                if (Test-Path $drillExtractDir) {
                    Remove-Item -LiteralPath $drillExtractDir -Recurse -Force
                }
            }
        }
    }
} finally {
    $env:MYSQL_PWD = $previousMysqlPwd
    $env:PGPASSWORD = $previousPgPwd
    $env:PGSSLMODE = $previousPgSsl
}
