param([switch]$SkipBenchmark)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$docs = Join-Path $root 'docs'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$compose = @('compose','-p','isit-lab11-own','-f',(Join-Path $root 'src/docker-compose.yml'))
$oldDb = $env:DB_PORT; $oldRedis = $env:REDIS_PORT
function Run-Compose {
    param([string[]]$Arguments,[string]$Log='')
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $lines = @(& docker @compose @Arguments 2>&1 | ForEach-Object { $_.ToString(); })
        $code = $LASTEXITCODE
    } finally { $ErrorActionPreference = $old }
    foreach ($line in $lines) { Write-Host $line }
    if ($Log) { [IO.File]::WriteAllLines((Join-Path $docs $Log),[string[]]$lines,$utf8) }
    if ($code -ne 0) { throw "Docker command failed ($code): $($Arguments -join ' ')" }
}
function PHP {
    param([string[]]$Arguments,[string]$Log='')
    Run-Compose -Arguments (@('exec','-T','app','php') + $Arguments) -Log $Log
}
try {
    $env:DB_PORT='5437'; $env:REDIS_PORT='6383'
    Write-Host 'LAB11: start Docker (only the LAB11 database will be reset)' -ForegroundColor Cyan
    Run-Compose -Arguments @('up','-d','--build','--wait') -Log 'compose.txt'
    PHP -Arguments @('-m') -Log 'php-modules.txt'
    PHP -Arguments @('bin/reset-db.php') -Log 'reset.txt'
    PHP -Arguments @('bin/queue-check.php') -Log 'queue-check.txt'
    PHP -Arguments @('tests/api-tests.php') -Log 'api-tests.txt'
    PHP -Arguments @('bin/reset-db.php') -Log 'reset-before-cache.txt'
    PHP -Arguments @('tests/cache-tests.php') -Log 'cache-tests.txt'
    PHP -Arguments @('bin/reset-db.php') -Log 'reset-before-queue.txt'
    PHP -Arguments @('tests/queue-tests.php') -Log 'queue-tests.txt'
    if (-not $SkipBenchmark) {
        PHP -Arguments @('bin/reset-db.php') -Log 'reset-before-benchmark.txt'
        PHP -Arguments @('bin/bench-async.php','--n=5') -Log 'benchmark-run.txt'
    }
    PHP -Arguments @('bin/reset-db.php') -Log 'final-reset.txt'
    # Use only actually generated evidence; never assume a PASS count.
    $testLog = Get-Content (Join-Path $docs 'queue-tests.txt') -Encoding UTF8
    $summary = ($testLog | Where-Object { $_ -match '^Total:' } | Select-Object -Last 1)
    if (-not $summary) { throw 'No test summary' }
    $readmePath = Join-Path $root 'README.md'
    $readme = [IO.File]::ReadAllText($readmePath)
    $bench = if ($SkipBenchmark) { 'Benchmark skipped in this run.' } else { 'Benchmark: [actual measurements](docs/benchmark.md), [chart](images/benchmark.svg).' }
    $actual = "<!-- RESULTS_START -->`n`nQueue tests: $summary. [Expected and actual results](docs/testing.md).`n`nRegression checks: [API](docs/api-tests.txt), [cache](docs/cache-tests.txt).`n`n$bench`n`n<!-- RESULTS_END -->"
    $readme = [regex]::Replace($readme,'(?s)<!-- RESULTS_START -->.*?<!-- RESULTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m) $actual})
    [IO.File]::WriteAllText($readmePath,$readme,$utf8)
    Write-Host 'ALL REQUESTED CHECKS FINISHED. See lab11/docs and images.' -ForegroundColor Green
    Write-Host 'Application: http://127.0.0.1:8013/client/'
} finally { $env:DB_PORT=$oldDb; $env:REDIS_PORT=$oldRedis }
