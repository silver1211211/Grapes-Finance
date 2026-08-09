$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location $projectRoot

$phpExecutable = Get-ChildItem 'C:\laragon\bin\php' -Recurse -Filter php.exe -ErrorAction SilentlyContinue |
    Sort-Object FullName -Descending |
    Select-Object -First 1 -ExpandProperty FullName

if (-not $phpExecutable) {
    throw 'Laragon PHP was not found under C:\laragon\bin\php.'
}

$mysqlListener = Get-NetTCPConnection -State Listen -LocalPort 3306 -ErrorAction SilentlyContinue
if (-not $mysqlListener) {
    $mysqlExecutable = Get-ChildItem 'C:\laragon\bin\mysql' -Recurse -Filter mysqld.exe -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending |
        Select-Object -First 1 -ExpandProperty FullName
    $mysqlConfig = Get-ChildItem 'C:\laragon\bin\mysql' -Recurse -Filter my.ini -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending |
        Select-Object -First 1 -ExpandProperty FullName

    if (-not $mysqlExecutable -or -not $mysqlConfig) {
        throw 'Laragon MySQL was not found. Start Laragon before running npm run dev.'
    }

    Write-Host 'Starting Laragon MySQL...'
    Start-Process -FilePath $mysqlExecutable -ArgumentList "--defaults-file=$mysqlConfig" -WindowStyle Hidden

    $mysqlDeadline = (Get-Date).AddSeconds(60)
    do {
        Start-Sleep -Milliseconds 500
        $mysqlListener = Get-NetTCPConnection -State Listen -LocalPort 3306 -ErrorAction SilentlyContinue
    } until ($mysqlListener -or (Get-Date) -gt $mysqlDeadline)

    if (-not $mysqlListener) {
        throw 'MySQL did not become available on port 3306.'
    }
}

$phpDirectory = Split-Path -Parent $phpExecutable
$env:Path = "$phpDirectory;$env:Path"

Write-Host 'Application: http://127.0.0.1:8000'
Write-Host 'Admin:       http://127.0.0.1:8000/admin/login'

& "$projectRoot\node_modules\.bin\concurrently.cmd" `
    --names "laravel,scheduler,vite" `
    --prefix-colors "magenta,yellow,cyan" `
    --kill-others-on-fail `
    "php artisan serve --host=127.0.0.1 --port=8000" `
    "php artisan schedule:work" `
    "vite"

exit $LASTEXITCODE
