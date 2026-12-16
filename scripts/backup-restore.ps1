param(
    [string]$DbHost = '127.0.0.1',
    [int]$DbPort = 3306,
    [string]$DbUser = 'root',
    [string]$DbPassword = '',
    [string]$DbName = 'capstone36',
    [string]$BackupRoot = 'storage/backups',
    [switch]$RestoreDrill
)

$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent $PSScriptRoot
$timestamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$backupDir = Join-Path $repoRoot (Join-Path $BackupRoot $timestamp)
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
$dumpArgs = @("--host=$DbHost", "--port=$DbPort", "--user=$DbUser", '--single-transaction', '--routines', '--triggers', $DbName)
if ($DbPassword -ne '') {
    $dumpArgs += "--password=$DbPassword"
}

Write-Host "[BACKUP] Dumping MariaDB database '$DbName' -> $sqlFile"
& $mysqldump @dumpArgs | Out-File -FilePath $sqlFile -Encoding utf8
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile) -or (Get-Item $sqlFile).Length -lt 100) {
    throw "mysqldump failed for database $DbName."
}

$privateDirs = @(
    'backend\storage\app\templates',
    'backend\storage\app\generated_docs',
    'backend\storage\app\payment_proofs',
    'backend\storage\app\purchase_payment_proofs'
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

if ($RestoreDrill) {
    if (-not $mysql) {
        throw 'mysql binary not found for restore drill.'
    }
    $drillDb = "caps_restore_drill_${timestamp}"
    $baseArgs = @("--host=$DbHost", "--port=$DbPort", "--user=$DbUser")
    if ($DbPassword -ne '') {
        $baseArgs += "--password=$DbPassword"
    }

    try {
        Write-Host "[RESTORE DRILL] Creating isolated temporary database '$drillDb'..."
        & $mysql @baseArgs -e "CREATE DATABASE ``$drillDb`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        if ($LASTEXITCODE -ne 0) { throw "Failed creating drill DB $drillDb." }

        Write-Host "[RESTORE DRILL] Restoring SQL dump into '$drillDb'..."
        Get-Content -Raw -Path $sqlFile | & $mysql @baseArgs $drillDb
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
