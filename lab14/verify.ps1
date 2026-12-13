param(
    [ValidateSet('Setup','All')][string]$Phase = 'All',
    [string]$ProjectName = 'isit-lab14-own',
    [int]$AppPort = 8019,
    [int]$DbPort = 5443,
    [int]$RedisPort = 6389,
    [int]$ClickHousePort = 8125,
    [int]$GrafanaPort = 3002,
    [int]$SearchPort = 9205,
    [switch]$WithSearch,
    [switch]$FreshBase
)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$docs = Join-Path $root 'docs'
$images = Join-Path $root 'images'
$null = New-Item -ItemType Directory -Force $docs,$images
$utf8 = New-Object System.Text.UTF8Encoding($false)
if ($ProjectName -notmatch '^isit-lab14-[a-z0-9-]+$') { throw 'Use an isolated LAB14 project name' }
$compose = @('compose','-p',$ProjectName,'-f',(Join-Path $root 'src/docker-compose.yml'))
$names = @('DB_PORT','REDIS_PORT','APP_PORT','CLICKHOUSE_PORT','GRAFANA_PORT','OPENSEARCH_PORT','LAB14_PHP_BASE','COMPOSE_PROFILES','LAB14_NET_PREFIX','EVENT_EXPORT_MODE','LAB14_SKIP_SEARCH')
$old = @{}; foreach($name in $names) { $old[$name] = [Environment]::GetEnvironmentVariable($name,'Process') }
function Run-Compose {
    param([string[]]$Arguments,[string]$Log='')
    $previous = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try {
        $lines = @(& docker @compose @Arguments 2>&1 | ForEach-Object { $_.ToString() })
        $code = $LASTEXITCODE
    } finally { $ErrorActionPreference = $previous }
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
    $env:DB_PORT="$DbPort"; $env:REDIS_PORT="$RedisPort"; $env:APP_PORT="$AppPort"; $env:CLICKHOUSE_PORT="$ClickHousePort"; $env:GRAFANA_PORT="$GrafanaPort"; $env:OPENSEARCH_PORT="$SearchPort"
    $env:COMPOSE_PROFILES = if($WithSearch){'search'}else{''}
    $env:LAB14_SKIP_SEARCH = if($WithSearch){'0'}else{'1'}
    $env:EVENT_EXPORT_MODE='watermark'
    if (-not $env:LAB14_NET_PREFIX) { $env:LAB14_NET_PREFIX = if($ProjectName -eq 'isit-lab14-own'){'10.214.14'}else{'10.214.15'} }
    if($FreshBase){$env:LAB14_PHP_BASE='php:8.4-cli'}
    elseif(-not $env:LAB14_PHP_BASE){
        $tags=@(docker image ls --format '{{.Repository}}:{{.Tag}}')
        if($LASTEXITCODE -ne 0){throw 'Docker is not running'}
        if($tags -contains 'isit-lab11-php-base:local'){$env:LAB14_PHP_BASE='isit-lab11-php-base:local'}
        else{$env:LAB14_PHP_BASE='php:8.4-cli'}
    }
    Write-Host "LAB14 $Phase : $ProjectName, PHP base $env:LAB14_PHP_BASE; only isolated LAB14 data reset" -ForegroundColor Cyan
    [IO.File]::WriteAllText((Join-Path $docs 'environment.txt'),"UTC: $([DateTime]::UtcNow.ToString('o'))`nProject: $ProjectName`nPHP base: $env:LAB14_PHP_BASE`nPorts: $AppPort/$DbPort/$RedisPort/$ClickHousePort/$GrafanaPort/$SearchPort`nNetwork: $env:LAB14_NET_PREFIX.0/24`nSearch enabled: $WithSearch`n",$utf8)
    Run-Compose -Arguments @('--profile','background','--profile','search','stop','worker','search-worker','events-worker')
    if(-not $WithSearch){Run-Compose -Arguments @('--profile','search','stop','opensearch')}
    $services=@('db','redis','clickhouse','app');if($WithSearch){$services+= 'opensearch'}
    Run-Compose -Arguments (@('up','-d','--build','--wait','--wait-timeout','300')+$services) -Log 'compose.txt'
    PHP -Arguments @('-m') -Log 'php-modules.txt'
    PHP -Arguments @('bin/reset-db.php') -Log 'reset.txt'
    PHP -Arguments @('bin/clickhouse-check.php') -Log 'clickhouse-check.txt'
    Run-Compose -Arguments @('up','-d','grafana') -Log 'grafana-start.txt'
    if($Phase -eq 'Setup'){
        Write-Host 'LAB14 SETUP PASSED (ClickHouse live; Grafana plugin and panels still require testing).' -ForegroundColor Green
        Write-Host "Application: http://127.0.0.1:$AppPort/client/"
        Write-Host "Grafana: http://127.0.0.1:$GrafanaPort/d/lab14-events"
        return
    }
    $groups=@('api-tests','cache-tests','queue-tests','events-unit','events-tests')
    foreach($name in $groups){
        PHP -Arguments @('bin/reset-db.php')
        PHP -Arguments @("tests/$name.php") -Log "$name.txt"
    }
    Run-Compose -Arguments @('stop','redis')
    try {PHP -Arguments @('tests/events-outage.php') -Log 'events-outage.txt'} finally {Run-Compose -Arguments @('up','-d','--wait','redis')}
    if($WithSearch){
        PHP -Arguments @('bin/reset-db.php')
        PHP -Arguments @('tests/search-unit.php') -Log 'search-unit.txt'
        PHP -Arguments @('tests/search-tests.php') -Log 'search-tests.txt'
        $groups+=@('search-unit','search-tests')
    }
    PHP -Arguments @('bin/reset-db.php')
    Run-Compose -Arguments @('exec','-T','-e','CLICKHOUSE_URL=http://127.0.0.1:1','app','php','tests/clickhouse-connection-fail.php') -Log 'clickhouse-connection-fail.txt'
    PHP -Arguments @('tests/analytics-tests.php') -Log 'analytics-tests.txt'
    $groups+='analytics-tests'
    PHP -Arguments @('bin/retention.php','--enable') -Log 'retention-enabled.txt'
    PHP -Arguments @('bin/retention.php','--disable') -Log 'retention-disabled.txt'
    Run-Compose -Arguments @('stop','clickhouse')
    try {PHP -Arguments @('tests/clickhouse-outage.php') -Log 'clickhouse-outage.txt'} finally {Run-Compose -Arguments @('up','-d','--wait','--wait-timeout','240','clickhouse')}
    PHP -Arguments @('tests/clickhouse-outage.php','--recover') -Log 'clickhouse-recovery.txt'
    # Reset just the educational data before the analysis dataset, retain measured logs.
    PHP -Arguments @('bin/reset-db.php') -Log 'analytics-reset.txt'
    PHP -Arguments @('bin/seed-events.php') -Log 'seed-events.txt'
    PHP -Arguments @('bin/seed-search-events.php') -Log 'seed-search-events.txt'
    PHP -Arguments @('bin/export-events.php','--status') -Log 'export-before.txt'
    PHP -Arguments @('bin/export-events.php','--all') -Log 'export-after.txt'
    PHP -Arguments @('bin/export-events.php','--all') -Log 'export-repeat.txt'
    PHP -Arguments @('tests/analytics-compare.php') -Log 'analytics-compare.txt'
    $groups+='analytics-compare'
    PHP -Arguments @('bin/analytics-ch.php') -Log 'analytics-results.txt'
    PHP -Arguments @('bin/copy-quality.php') -Log 'copy-quality.txt'
    PHP -Arguments @('bin/analysis-report.php') -Log 'analysis.txt'
    PHP -Arguments @('tests/grafana-tests.php') -Log 'grafana-tests.txt'
    $groups+='grafana-tests'
    PHP -Arguments @('bin/seed-clickhouse.php','5000000') -Log 'seed-clickhouse.txt'
    PHP -Arguments @('bin/load-bigevents.php') -Log 'load-bigevents.txt'
    PHP -Arguments @('bin/benchmark-ch.php') -Log 'benchmark.txt'
    $summary=@(); $total=0; $passed=0
    foreach($name in $groups){
        $line=((Get-Content (Join-Path $docs "$name.txt") -Encoding UTF8 | Where-Object {$_ -match '^(Total|Passed|Failed):'}) -join '; ')
        $summary+="${name}: $line"
        if($line -notmatch 'Total:\s*(\d+)'){throw "Missing total: $name"};$total+=[int]$Matches[1]
        if($line -notmatch 'Passed:\s*(\d+)'){throw "Missing passed: $name"};$passed+=[int]$Matches[1]
    }
    if($total -ne $passed){throw 'Failed assertions'}
    $summary+="Total automated assertions: $passed/$total"
    $summary+='Redis outage: PASS; ClickHouse outage and recovery: PASS'
    $summary+='Copy quality: PASS; Grafana live queries: PASS; benchmark: PASS'
    $summary+="OpenSearch regression enabled: $WithSearch"
    [IO.File]::WriteAllText((Join-Path $docs 'results.txt'),(($summary -join "`n")+"`n"),$utf8)
    $bench=Get-Content (Join-Path $docs 'benchmark.json') -Raw -Encoding UTF8 | ConvertFrom-Json
    $actual="<!-- RESULTS_START -->`n`n"+(($summary|ForEach-Object{'- '+$_}) -join "`n")+"`n`n"
    $actual+='Количество строк в каждой базе: '+$bench.count+".`n`n"
    $actual+="| Запрос | PostgreSQL, мс | ClickHouse, мс | PG/CH | Совпадение |`n|---|---:|---:|---:|---|`n"
    foreach($r in $bench.rows){$actual+="| $($r.query) | $($r.'PG ms') | $($r.'CH ms') | $($r.'PG/CH') | $($r.equal) |`n"}
    $actual+="`nРазмер PostgreSQL (с индексами): $($bench.pg_bytes) байт; ClickHouse (активные части): $($bench.ch_bytes) байт.`n`n"
    $actual+="Материализованное представление: исходная таблица $($bench.raw_ms) мс, агрегаты $($bench.mv_ms) мс.`n`n"
    $actual+="![Сравнение времени](images/benchmark.svg)`n`n"
    $actual+="- [Результаты запросов](docs/analytics-results.md)`n- [Сверка с PostgreSQL](docs/analytics-comparison.md)`n- [Анализ активности](docs/analysis.md)`n- [Отчёт качества копии](docs/copy-quality.md)`n- [Сравнение скорости и анализ](docs/benchmark.md)`n- [Ожидаемые и фактические результаты](docs/analytics-testing.md)`n- [Проверка Grafana](docs/grafana-testing.md)`n- [Отказ ClickHouse](docs/clickhouse-outage.txt)`n- [Восстановление](docs/clickhouse-recovery.txt)`n`n<!-- RESULTS_END -->"
    $readmePath=Join-Path $root 'README.md';$readme=[IO.File]::ReadAllText($readmePath)
    $readme=[regex]::Replace($readme,'(?s)<!-- RESULTS_START -->.*?<!-- RESULTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m)$actual})
    [IO.File]::WriteAllText($readmePath,$readme,$utf8)
    & (Join-Path $root 'embed-screenshots.ps1')
    Write-Host "`n=== RESULTS ===" -ForegroundColor Cyan
    $summary|ForEach-Object{Write-Host $_}
    Write-Host 'LAB14 VERIFICATION PASSED' -ForegroundColor Green
    Write-Host "Grafana: http://127.0.0.1:$GrafanaPort/d/lab14-events"
    Write-Host "Application: http://127.0.0.1:$AppPort/client/"
} finally {foreach($name in $names){[Environment]::SetEnvironmentVariable($name,$old[$name],'Process')}}
