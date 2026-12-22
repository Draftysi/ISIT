param(
    [string]$ProjectName = 'isit-lab13-own',
    [int]$AppPort = 8017,
    [int]$DbPort = 5441,
    [int]$RedisPort = 6387,
    [int]$SearchPort = 9203,
    [switch]$SkipRegression,
    [switch]$FreshBase
)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$docs = Join-Path $root 'docs'
$images = Join-Path $root 'images'
$null = New-Item -ItemType Directory -Force $docs,$images
$utf8 = New-Object System.Text.UTF8Encoding($false)
if ($ProjectName -notmatch '^isit-lab13-[a-z0-9-]+$') { throw 'Use an isolated LAB13 project name' }
$compose = @('compose','-p',$ProjectName,'-f',(Join-Path $root 'src/docker-compose.yml'))
$oldDb = $env:DB_PORT; $oldRedis = $env:REDIS_PORT; $oldApp = $env:APP_PORT; $oldBase = $env:LAB13_PHP_BASE; $oldProfiles = $env:COMPOSE_PROFILES; $oldSearch = $env:OPENSEARCH_PORT; $oldNet = $env:LAB13_NET_PREFIX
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
    $env:DB_PORT="$DbPort"; $env:REDIS_PORT="$RedisPort"; $env:APP_PORT="$AppPort"; $env:COMPOSE_PROFILES=''; $env:OPENSEARCH_PORT="$SearchPort"
    # Different private subnets for the original project and a clean clone.
    if (-not $env:LAB13_NET_PREFIX) {
        $env:LAB13_NET_PREFIX = if ($ProjectName -eq 'isit-lab13-own') { '10.213.13' } else { '10.213.14' }
    }
    if ($FreshBase) { $env:LAB13_PHP_BASE='php:8.4-cli' }
    elseif (-not $env:LAB13_PHP_BASE) {
        $tags = @(docker image ls --format '{{.Repository}}:{{.Tag}}')
        if ($LASTEXITCODE -ne 0) { throw 'Docker is not running' }
        if ($tags -contains 'isit-lab11-php-base:local') { $env:LAB13_PHP_BASE='isit-lab11-php-base:local' }
        elseif ($tags -contains 'isit-lab11-own-app:latest') { $env:LAB13_PHP_BASE='isit-lab11-own-app:latest' }
        else { $env:LAB13_PHP_BASE='php:8.4-cli' }
    }
    Write-Host "LAB13: $ProjectName, base $env:LAB13_PHP_BASE (only LAB13 data reset)" -ForegroundColor Cyan
    [IO.File]::WriteAllText((Join-Path $docs 'environment.txt'),"UTC: $([DateTime]::UtcNow.ToString('o'))`nProject: $ProjectName`nPHP base: $env:LAB13_PHP_BASE`nPorts: $AppPort/$DbPort/$RedisPort/$SearchPort`nNetwork: $env:LAB13_NET_PREFIX.0/24`n",$utf8)
    Run-Compose -Arguments @('--profile','background','stop','worker','search-worker')
    Run-Compose -Arguments @('up','-d','--build','--wait','--wait-timeout','240','db','redis','opensearch','app') -Log 'compose.txt'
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
    # Real 503 while only the isolated LAB13 Redis is stopped.
    Run-Compose -Arguments @('stop','redis')
    try { PHP -Arguments @('tests/events-outage.php') -Log 'events-outage.txt' }
    finally { Run-Compose -Arguments @('up','-d','--wait','redis') }
    # New search suite uses a fresh five-booking database and a stopped search worker.
    PHP -Arguments @('bin/reset-db.php')
    PHP -Arguments @('bin/search-check.php') -Log 'search-check.txt'
    PHP -Arguments @('tests/search-unit.php') -Log 'search-unit.txt'
    PHP -Arguments @('tests/search-connection-fail.php') -Log 'search-connection-fail.txt'
    PHP -Arguments @('tests/search-tests.php') -Log 'search-tests.txt'
    Run-Compose -Arguments @('stop','opensearch')
    try { PHP -Arguments @('tests/search-outage.php') -Log 'search-outage.txt' }
    finally { Run-Compose -Arguments @('up','-d','--wait','--wait-timeout','240','opensearch') }
    PHP -Arguments @('bin/worker.php','--queue=search','--until-empty') -Log 'search-recovery-worker.txt'
    PHP -Arguments @('tests/search-recovery.php') -Log 'search-recovery.txt'
    PHP -Arguments @('bin/search-analytics.php') -Log 'search-analytics.txt'
    PHP -Arguments @('bin/search-compare.php','small') -Log 'benchmark-small.txt'
    PHP -Arguments @('bin/load-searchdata.php','100000') -Log 'load-searchdata.txt'
    PHP -Arguments @('bin/reindex.php') -Log 'reindex-large.txt'
    PHP -Arguments @('bin/search-compare.php','large') -Log 'benchmark-large.txt'
    PHP -Arguments @('bin/search-chart.php')
    PHP -Arguments @('bin/reset-db.php') -Log 'final-reset.txt'
    PHP -Arguments @('bin/search-check.php') -Log 'final-search-check.txt'
    Get-ChildItem $docs -Filter '*.err' | Where-Object Length -eq 0 | Remove-Item
    $summary = @(); $totalTests=0; $passedTests=0
    $groups = @('events-unit','events-tests','search-unit','search-tests')
    if (-not $SkipRegression) { $groups = @('api-tests','cache-tests','queue-tests') + $groups }
    foreach ($name in $groups) {
        $line = ((Get-Content (Join-Path $docs "$name.txt") -Encoding UTF8 | Where-Object { $_ -match '^(Total|Passed|Failed):' }) -join '; ')
        $summary += ("${name}: " + $line)
        if ($line -notmatch 'Total:\s*(\d+)') { throw "Missing total: $name" }; $totalTests += [int]$Matches[1]
        if ($line -notmatch 'Passed:\s*(\d+)') { throw "Missing passed: $name" }; $passedTests += [int]$Matches[1]
    }
    if ($totalTests -ne $passedTests) { throw 'Some tests failed' }
    $summary += "Total automated assertions: $passedTests/$totalTests"
    $summary += 'events-outage: PASS; wrong search port: PASS; search-outage: PASS; search-recovery: PASS'
    $summary += 'Small and large comparison: PASS; final reset and search check: PASS'
    [IO.File]::WriteAllText((Join-Path $docs 'results.txt'),(($summary -join "`n")+"`n"),$utf8)
    $readmePath = Join-Path $root 'README.md'
    $readme = [IO.File]::ReadAllText($readmePath)
    $actual = "<!-- RESULTS_START -->`n`n" + (($summary | ForEach-Object { '- ' + $_ }) -join "`n") + "`n`n"
    $actual += @'
- [Ожидаемые и фактические результаты](docs/search-testing.md)
- [Регрессия журнала](docs/regression-events.md)
- [Проверка отключения OpenSearch](docs/search-outage.txt)
- [Восстановление](docs/search-recovery.txt)
- [Аналитика поисковых запросов](docs/search-analytics.md)
- [Полное сравнение на малой базе](docs/benchmark-small.md)
- [Полное сравнение на большой базе](docs/benchmark-large.md)
- [Массовая индексация](docs/reindex-large.txt)

'@
    $load = Get-Content (Join-Path $docs 'reindex-large.txt') -Raw -Encoding UTF8 | ConvertFrom-Json
    $actual += "`nМассовая индексация: $($load.count) документов за $($load.seconds) с; $($load.documents_per_second) документов/с. `n`n"
    foreach ($mode in @('small','large')) {
        $report = [IO.File]::ReadAllText((Join-Path $docs "benchmark-$mode.md"))
        $report = [regex]::Replace($report,'(?m)^# ','### ')
        $report = [regex]::Replace($report,'(?m)^## ','#### ')
        $actual += "`n$report`n"
    }
    $actual += "`n![Сравнение времени поиска на большой базе](images/search-benchmark.svg)`n`n<!-- RESULTS_END -->"
    $readme = [regex]::Replace($readme,'(?s)<!-- RESULTS_START -->.*?<!-- RESULTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m) $actual})
    [IO.File]::WriteAllText($readmePath,$readme,$utf8)
    & (Join-Path $root 'embed-screenshots.ps1')
    Write-Host "`n=== RESULTS ===" -ForegroundColor Cyan
    $summary | ForEach-Object { Write-Host $_ }
    Write-Host 'LAB13 VERIFICATION PASSED. See lab13/docs and images.' -ForegroundColor Green
    Write-Host "Application: http://127.0.0.1:$AppPort/client/"
} finally { $env:DB_PORT=$oldDb; $env:REDIS_PORT=$oldRedis; $env:APP_PORT=$oldApp; $env:LAB13_PHP_BASE=$oldBase; $env:COMPOSE_PROFILES=$oldProfiles; $env:OPENSEARCH_PORT=$oldSearch; $env:LAB13_NET_PREFIX=$oldNet }
