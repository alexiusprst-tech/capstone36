param(
    [string]$DbHost = '127.0.0.1',
    [int]$DbPort = 3306,
    [string]$DbUser = 'root',
    [string]$DbPassword = '',
    [string]$DbName = 'capstone36',
    [string]$BackupRoot = 'backend/storage/app/backups',
    [int]$KeepDays = 14,
    [switch]$RestoreDrill
)

$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent $PSScriptRoot
$timestamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$backupDir = Join-Path $repoRoot (Join-Path $BackupRoot "snapshot_${timestamp}")
New-Item -ItemType Directory -Force -Path $backupDir | Out-Null

$mysqldumpCmd = Get-Command mysqldump -ErrorAction SilentlyContinue
$mysqldump = if ($mysqldumpCmd) { $mysqldumpCmd.Source } else { $null }
if (-not $mysqldump -and (Test-Path 'C:\xampp\mysql\bin\mysqldump.exe')) {
    $mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe'
}
$mysqlCmd = Get-Command mysql -ErrorAction SilentlyContinue
$mysql = if ($mysqlCmd) { $mysqlCmd.Source } else { $null }
if (-not $mysql -and (Test-Path 'C:\xampp\mysql\bin\mysql.exe')) {
    $mysql = 'C:\xampp\mysql\bin\mysql.exe'
}

if (-not $mysqldump) {
    throw 'mysqldump binary not found in PATH or C:\xampp\mysql\bin.'
}

$sqlFile = Join-Path $backupDir "${DbName}_${timestamp}.sql"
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
$previousMysqlPwd = $env:MYSQL_PWD
if ($DbPassword -ne '') {
    $env:MYSQL_PWD = $DbPassword
}

try {
    Write-Host "[BACKUP] Dumping MySQL database '$DbName' -> $sqlFile"
    & $mysqldump @dumpArgs
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile) -or (Get-Item $sqlFile).Length -lt 100) {
        throw "mysqldump failed for database $DbName."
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
        } finally {
            Write-Host "[RESTORE DRILL] Dropping temporary database '$drillDb'..."
            & $mysql @baseArgs -e "DROP DATABASE IF EXISTS ``$drillDb``;"
        }
    }
} finally {
    $env:MYSQL_PWD = $previousMysqlPwd
}
