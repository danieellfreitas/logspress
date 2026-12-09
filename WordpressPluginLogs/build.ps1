# Builds dist/logspress.zip (installable through Plugins > Add New > Upload Plugin).
# Uses Windows built-in bsdtar (tar.exe -a) so entry paths use "/" (Compress-Archive on
# Windows PowerShell 5.1 may write "\", which breaks extraction on Linux servers) and
# works even under ConstrainedLanguage mode where Add-Type is blocked.

$ErrorActionPreference = 'Stop'

$root = $PSScriptRoot
$dist = Join-Path $root 'dist'
$zip  = Join-Path $dist 'logspress.zip'

New-Item -ItemType Directory -Force $dist | Out-Null
if (Test-Path $zip) { Remove-Item $zip -Force }

& tar.exe -a -c -f $zip -C $root `
    --exclude='logspress/README.md' `
    --exclude='logspress/docs' `
    --exclude='logspress/.distignore' `
    --exclude='logspress/.git' `
    --exclude='logspress/.gitignore' `
    --exclude='logspress/.gitattributes' `
    --exclude='*/.DS_Store' `
    --exclude='*/Thumbs.db' `
    logspress

if ($LASTEXITCODE -ne 0) {
    throw "tar.exe exited with code $LASTEXITCODE"
}

Write-Host "Created $zip"
