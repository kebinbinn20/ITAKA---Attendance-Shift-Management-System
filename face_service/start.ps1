$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $projectRoot '.env'
$python = Join-Path $PSScriptRoot '.venv\Scripts\python.exe'

if (-not (Test-Path $envFile)) {
    throw 'File .env tidak ditemukan di root project.'
}

$tokenLine = Get-Content $envFile | Where-Object { $_ -match '^FACE_SERVICE_TOKEN=' } | Select-Object -First 1
if (-not $tokenLine) {
    throw 'FACE_SERVICE_TOKEN belum diatur pada file .env.'
}

$token = ($tokenLine -split '=', 2)[1].Trim().Trim('"').Trim("'")
if ([string]::IsNullOrWhiteSpace($token)) {
    throw 'FACE_SERVICE_TOKEN pada file .env masih kosong.'
}

if (-not (Test-Path $python)) {
    throw 'Python virtual environment belum tersedia. Jalankan setup face_service terlebih dahulu.'
}

$env:FACE_SERVICE_TOKEN = $token
& $python (Join-Path $PSScriptRoot 'app.py')
