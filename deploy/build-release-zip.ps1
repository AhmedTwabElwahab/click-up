param(
    [switch]$SkipComposer,
    [switch]$SkipVite
)

$ErrorActionPreference = 'Stop'

$RootDir = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$StageDir = Join-Path $env:TEMP ('clickup-core-release-' + [guid]::NewGuid().ToString('N').Substring(0, 8))
$OutZip = Join-Path $RootDir 'deploy\clickup-core-release.zip'

Write-Host "==> Preparing ClickUp Core production release package..." -ForegroundColor Cyan

Push-Location $RootDir
try {
    if (-not $SkipVite) {
        Write-Host "[1/5] Building production Vite assets..." -ForegroundColor Yellow
        & npm.cmd run build
        if ($LASTEXITCODE -ne 0) { throw "Vite build failed with exit code $LASTEXITCODE." }
    }

    if (Test-Path (Join-Path $RootDir 'public\hot')) {
        Remove-Item -Force (Join-Path $RootDir 'public\hot')
    }

    Write-Host "[2/5] Staging clean application files into $StageDir ..." -ForegroundColor Yellow
    New-Item -ItemType Directory -Path $StageDir -Force | Out-Null

    $ExcludeDirs = @(
        '.git',
        '.idea',
        '.vscode',
        '.fleet',
        'node_modules',
        'tests',
        'vendor'
    )
    $ExcludeFiles = @(
        '.env',
        '.env.backup',
        '.env.production',
        '.phpunit.result.cache',
        'phpunit.xml',
        'start-project.bat',
        'u260370518_beet_db.json',
        'clickup-core-release.zip',
        'npm-debug.log',
        'yarn-error.log'
    )

    $robocopyArgs = @(
        $RootDir,
        $StageDir,
        '/E',
        '/NFL', '/NDL', '/NJH', '/NJS', '/NC', '/NS',
        '/XD'
    ) + $ExcludeDirs + @('/XF') + $ExcludeFiles

    & robocopy @robocopyArgs | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Robocopy failed with exit code $LASTEXITCODE." }

    # Clean local runtime caches, compiled views, sessions, logs, and local bootstrap cache
    Write-Host "[3/5] Purging local logs, sessions, compiled views, and bootstrap cache..." -ForegroundColor Yellow
    $CleanDirs = @(
        'bootstrap\cache',
        'storage\logs',
        'storage\app\workspaces',
        'storage\framework\views',
        'storage\framework\sessions',
        'storage\framework\cache\data',
        'storage\framework\testing'
    )
    foreach ($rel in $CleanDirs) {
        $dir = Join-Path $StageDir $rel
        if (Test-Path $dir) {
            Get-ChildItem -Path $dir -Force | Where-Object { $_.Name -ne '.gitignore' } | Remove-Item -Recurse -Force
        } else {
            New-Item -ItemType Directory -Path $dir -Force | Out-Null
        }
    }

    # Remove dev-only files inside staged deploy/
    Remove-Item -Force -ErrorAction SilentlyContinue (Join-Path $StageDir 'deploy\build-release-zip.ps1')
    Remove-Item -Force -ErrorAction SilentlyContinue (Join-Path $StageDir 'deploy\*.zip')

    if (-not $SkipComposer) {
        Write-Host "[4/5] Installing production-only Composer dependencies (--no-dev --optimize-autoloader)..." -ForegroundColor Yellow
        Push-Location $StageDir
        try {
            & composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
            if ($LASTEXITCODE -ne 0) { throw "Composer production install failed with exit code $LASTEXITCODE." }
        } finally {
            Pop-Location
        }
    }

    # Ensure bootstrap/cache has NO Windows absolute paths so Linux hosting discovers packages cleanly
    Get-ChildItem -Path (Join-Path $StageDir 'bootstrap\cache') -Filter '*.php' -Force -ErrorAction SilentlyContinue | Remove-Item -Force

    Write-Host "[5/5] Compressing Linux-safe POSIX release archive to $OutZip ..." -ForegroundColor Yellow
    if (Test-Path $OutZip) { Remove-Item -Force $OutZip }

    $zipPhp = Join-Path $env:TEMP ('clickup-zip-' + [guid]::NewGuid().ToString('N').Substring(0, 8) + '.php')
    @'
<?php
$stage = rtrim(str_replace('\\', '/', $argv[1]), '/');
$out   = $argv[2];
$zip   = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Unable to create zip archive: $out\n");
    exit(1);
}
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($it as $item) {
    $full = str_replace('\\', '/', $item->getPathname());
    $rel  = ltrim(substr($full, strlen($stage)), '/');
    if ($rel === '') {
        continue;
    }
    if ($item->isDir()) {
        $zip->addEmptyDir($rel);
    } else {
        $zip->addFile($item->getPathname(), $rel);
    }
}
$zip->close();
'@ | Set-Content -Path $zipPhp -Encoding UTF8

    try {
        & php $zipPhp $StageDir $OutZip
        if ($LASTEXITCODE -ne 0) { throw "POSIX zip creation failed with exit code $LASTEXITCODE." }
    } finally {
        Remove-Item -Force -ErrorAction SilentlyContinue $zipPhp
    }

    $sizeMb = [math]::Round((Get-Item $OutZip).Length / 1MB, 2)
    Write-Host "==> SUCCESS: Ready to upload -> $OutZip ($sizeMb MB)" -ForegroundColor Green
} finally {
    Pop-Location
    if (Test-Path $StageDir) {
        Remove-Item -Recurse -Force $StageDir -ErrorAction SilentlyContinue
    }
}
