param(
    [string]$ProjectName = 'isit-lab12-own',
    [int]$AppPort = 8015,
    [int]$DbPort = 5439,
    [int]$RedisPort = 6385,
    [switch]$SkipRegression,
    [switch]$FreshBase
)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$docs = Join-Path $root 'docs'
$images = Join-Path $root 'images'
$null = New-Item -ItemType Directory -Force $docs,$images
$utf8 = New-Object System.Text.UTF8Encoding($false)
if ($ProjectName -notmatch '^isit-lab12-[a-z0-9-]+$') { throw 'Use an isolated LAB12 project name' }
$compose = @('compose','-p',$ProjectName,'-f',(Join-Path $root 'src/docker-compose.yml'))
$oldDb = $env:DB_PORT; $oldRedis = $env:REDIS_PORT; $oldApp = $env:APP_PORT; $oldBase = $env:LAB12_PHP_BASE; $oldProfiles = $env:COMPOSE_PROFILES
function Run-Compose {
    param([string[]]$Arguments,[string]$Log='')
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try {
        $lines = @(& docker @compose @Arguments 2>&1 | ForEach-Object { $_.ToString() })
        $code = $LASTEXITCODE
    } finally { $ErrorActionPreference = $old }
    foreach ($line in $lines) { Write-Host $line }
    if ($Log) {
        $clean = @($lines | ForEach-Object { $_.TrimEnd() })
        [IO.File]::WriteAllText((Join-Path $docs $Log),(($clean -join "`n").TrimEnd()+"`n"),$utf8)
    }
    if ($code -ne 0) { throw "Docker command failed ($code): $($Arguments -join ' ')" }
}
function PHP {
    param([string[]]$Arguments,[string]$Log='')
    Run-Compose -Arguments (@('exec','-T','app','php') + $Arguments) -Log $Log
}
try {
    $env:DB_PORT="$DbPort"; $env:REDIS_PORT="$RedisPort"; $env:APP_PORT="$AppPort"; $env:COMPOSE_PROFILES=''
    if ($FreshBase) { $env:LAB12_PHP_BASE='php:8.4-cli' }
    elseif (-not $env:LAB12_PHP_BASE) {
        $tags = @(docker image ls --format '{{.Repository}}:{{.Tag}}')
        if ($LASTEXITCODE -ne 0) { throw 'Docker is not running' }
        if ($tags -contains 'isit-lab11-php-base:local') { $env:LAB12_PHP_BASE='isit-lab11-php-base:local' }
        elseif ($tags -contains 'isit-lab11-own-app:latest') { $env:LAB12_PHP_BASE='isit-lab11-own-app:latest' }
        else { $env:LAB12_PHP_BASE='php:8.4-cli' }
    }
    Write-Host "LAB12: $ProjectName, base $env:LAB12_PHP_BASE (only LAB12 data reset)" -ForegroundColor Cyan
    [IO.File]::WriteAllText((Join-Path $docs 'environment.txt'),"UTC: $([DateTime]::UtcNow.ToString('o'))`nProject: $ProjectName`nPHP base: $env:LAB12_PHP_BASE`nPorts: $AppPort/$DbPort/$RedisPort`n",$utf8)
    Run-Compose -Arguments @('--profile','background','stop','worker')
    Run-Compose -Arguments @('up','-d','--build','--wait','db','redis','app') -Log 'compose.txt'
    PHP -Arguments @('-m') -Log 'php-modules.txt'
    PHP -Arguments @('bin/reset-db.php') -Log 'reset.txt'
    if (-not $SkipRegression) {
        PHP -Arguments @('bin/queue-check.php') -Log 'queue-check.txt'
        PHP -Arguments @('tests/api-tests.php') -Log 'api-tests.txt'
        PHP -Arguments @('bin/reset-db.php')
        PHP -Arguments @('tests/cache-tests.php') -Log 'cache-tests.txt'
        PHP -Arguments @('bin/reset-db.php')
        PHP -Arguments @('tests/queue-tests.php') -Log 'queue-tests.txt'
        PHP -Arguments @('bin/reset-db.php')
    }
    PHP -Arguments @('tests/events-unit.php') -Log 'events-unit.txt'
    PHP -Arguments @('bin/events-check.php') -Log 'events-check.txt'
    PHP -Arguments @('tests/events-tests.php') -Log 'events-tests.txt'
    # Real 503 while only the isolated LAB12 Redis is stopped.
    Run-Compose -Arguments @('stop','redis')
    try { PHP -Arguments @('tests/events-outage.php') -Log 'events-outage.txt' }
    finally { Run-Compose -Arguments @('up','-d','--wait','redis') }
    PHP -Arguments @('bin/events-tail.php','--limit=20') -Log 'events-tail.txt'
    PHP -Arguments @('bin/seed-events.php','--count=20000') -Log 'seed-events.txt'
    PHP -Arguments @('bin/analytics.php') -Log 'analytics-run.txt'
    PHP -Arguments @('bin/index-benchmark.php') -Log 'index-benchmark.txt'
    Get-ChildItem $docs -Filter '*.err' | Where-Object Length -eq 0 | Remove-Item
    $summary = @()
    if (-not $SkipRegression) {
        foreach ($name in @('api-tests','cache-tests','queue-tests')) {
            $summary += ("${name}: " + ((Get-Content (Join-Path $docs "$name.txt") -Encoding UTF8 | Where-Object { $_ -match '^(Total|Passed|Failed):' }) -join '; '))
        }
    }
    $summary += ('events-unit: ' + ((Get-Content (Join-Path $docs 'events-unit.txt') -Encoding UTF8 | Where-Object { $_ -match '^Total:' } | Select-Object -Last 1)))
    $summary += ('events-tests: ' + ((Get-Content (Join-Path $docs 'events-tests.txt') -Encoding UTF8 | Where-Object { $_ -match '^Total:' } | Select-Object -Last 1)))
    $summary += 'events-outage: PASS (HTTP 503 and server_error)'
    $summary += 'analytics: PASS; index comparison: PASS'
    [IO.File]::WriteAllText((Join-Path $docs 'results.txt'),(($summary -join "`n")+"`n"),$utf8)
    $readmePath = Join-Path $root 'README.md'
    $readme = [IO.File]::ReadAllText($readmePath)
    $actual = "<!-- RESULTS_START -->`n`n" + (($summary | ForEach-Object { '- ' + $_ }) -join "`n") + "`n`n- [Тесты журнала](docs/testing.md)`n- [SQL, результаты и анализ](docs/analytics.md)`n- [Сравнение индекса](docs/index-benchmark.md)`n`n![Количество событий по типам](images/events-types.svg)`n`n<!-- RESULTS_END -->"
    $analytics = [IO.File]::ReadAllText((Join-Path $docs 'analytics.md'))
    $analytics = [regex]::Replace($analytics,'(?m)^# ','### ')
    $analytics = [regex]::Replace($analytics,'(?m)^## ','#### ')
    $index = [IO.File]::ReadAllText((Join-Path $docs 'index-benchmark.md'))
    $indexTable = [regex]::Match($index,'(?ms)^\|.*?(?=^## )').Value.Trim()
    $indexConclusion = ($index -split '\r?\n' | Where-Object { $_ -match '^(Results|Результаты запроса)' } | Select-Object -Last 1)
    $actual = $actual.Replace('<!-- RESULTS_END -->',"`n$analytics`n### Сравнение индекса`n`n$indexTable`n`n$indexConclusion`n`n<!-- RESULTS_END -->")
    $readme = [regex]::Replace($readme,'(?s)<!-- RESULTS_START -->.*?<!-- RESULTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m) $actual})
    [IO.File]::WriteAllText($readmePath,$readme,$utf8)
    # Embed real screenshots only if the user has saved them.
    & (Join-Path $root 'embed-screenshots.ps1')
    Write-Host "`n=== RESULTS ===" -ForegroundColor Cyan
    $summary | ForEach-Object { Write-Host $_ }
    Write-Host 'LAB12 VERIFICATION PASSED. See lab12/docs and images.' -ForegroundColor Green
    Write-Host "Application: http://127.0.0.1:$AppPort/client/"
} finally { $env:DB_PORT=$oldDb; $env:REDIS_PORT=$oldRedis; $env:APP_PORT=$oldApp; $env:LAB12_PHP_BASE=$oldBase; $env:COMPOSE_PROFILES=$oldProfiles }
