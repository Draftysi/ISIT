param([switch]$OwnOnly, [int]$N=40, [int]$Concurrency=8, [int]$Duration=3)
# Run from any directory. Only isolated lab10 databases are reset.
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$docs = Join-Path $root 'docs'
$images = Join-Path $root 'images'
New-Item -ItemType Directory -Force $docs,$images | Out-Null
$utf8 = New-Object System.Text.UTF8Encoding($false)
$oldDb = $env:DB_PORT; $oldRedis = $env:REDIS_PORT
function Run-Docker {
    param([string[]]$Arguments,[string]$Log='')
    $lines=New-Object 'System.Collections.Generic.List[string]'
    $prev=$ErrorActionPreference
    $ErrorActionPreference='Continue'
    & docker @Arguments 2>&1 | ForEach-Object { $line=$_.ToString(); Write-Host $line; $lines.Add($line) }
    $exitCode=$LASTEXITCODE
    $ErrorActionPreference=$prev
    if ($Log) { [IO.File]::WriteAllLines((Join-Path $docs $Log),$lines.ToArray(),$utf8) }
    if ($exitCode -ne 0) { throw "Docker command failed ($exitCode): $($Arguments -join ' ')" }
}
function DC {
    param([string[]]$Arguments,[string]$Log='')
    Run-Docker -Arguments ($script:compose + $Arguments) -Log $Log
}
try {
    $cpu=(Get-CimInstance Win32_Processor | Select-Object -First 1).Name
    $mem=[math]::Round((Get-CimInstance Win32_ComputerSystem).TotalPhysicalMemory/1GB,2)
    $os=(Get-CimInstance Win32_OperatingSystem).Caption
    [IO.File]::WriteAllLines((Join-Path $docs 'environment.txt'),@("CPU: $cpu","RAM: $mem GiB","Host OS: $os","Docker Desktop: Linux containers; PHP built-in server, 4 workers + parent"),$utf8)
    Run-Docker -Arguments @('info','--format','Docker VM: CPUs={{.NCPU}} RAM bytes={{.MemTotal}}') -Log 'docker-environment.txt'
    $dockerInfo=[IO.File]::ReadAllText((Join-Path $docs 'docker-environment.txt'))
    [IO.File]::AppendAllText((Join-Path $docs 'environment.txt'),$dockerInfo,$utf8)
    $stages=if($OwnOnly){@('src')}else{@('starter','src')}
    foreach($stage in $stages){
        $tag=if($stage -eq 'starter'){'starter'}else{'own'}
        if($stage -eq 'starter'){$env:DB_PORT='5434';$env:REDIS_PORT='6380'}else{$env:DB_PORT='5435';$env:REDIS_PORT='6381'}
        $script:compose=@('compose','-p',"isit-lab10-$tag",'-f',(Join-Path $root "$stage/docker-compose.yml"))
        Write-Host "=== $stage : start ===" -ForegroundColor Cyan
        DC -Arguments @('up','-d','--build','--wait') -Log "$tag-compose.txt"
        DC -Arguments @('exec','-T','app','php','-m') -Log "$tag-php-modules.txt"
        DC -Arguments @('exec','-T','app','php','bin/reset-db.php') -Log "$tag-reset.txt"
        DC -Arguments @('exec','-T','app','php','bin/redis-check.php') -Log "$tag-redis.txt"
        DC -Arguments @('exec','-T','app','php','bin/cache-demo.php') -Log "$tag-cache-demo.txt"
        DC -Arguments @('exec','-T','app','php','tests/api-tests.php','http://127.0.0.1:8000') -Log "$tag-api-tests.txt"
        if($stage -eq 'src'){DC -Arguments @('exec','-T','app','php','tests/cache-tests.php') -Log 'own-cache-tests.txt'}
        DC -Arguments @('exec','-T','app','php','bin/reset-db.php')
        DC -Arguments @('exec','-T','app','php','tests/outage.php','warm') -Log "$tag-outage-warm.txt"
        try {
            DC -Arguments @('stop','redis')
            DC -Arguments @('exec','-T','app','php','tests/outage.php','offline') -Log "$tag-outage-offline.txt"
        } finally {DC -Arguments @('up','-d','--wait','redis')}
        DC -Arguments @('exec','-T','app','php','tests/outage.php','recovered') -Log "$tag-outage-recovered.txt"
        DC -Arguments @('exec','-T','redis','redis-cli','--scan','--pattern',$(if($stage -eq 'starter'){'taskapp:*'}else{'roomapp10:*'})) -Log "$tag-redis-keys.txt"
        DC -Arguments @('exec','-T','redis','redis-cli','INFO','stats') -Log "$tag-redis-stats.txt"
        DC -Arguments @('exec','-T','app','php','bin/reset-db.php')
        DC -Arguments @('exec','-T','app','php','bin/load-bigdata.php') -Log "$tag-bigdata.txt"
        foreach($run in 1,2){
            DC -Arguments @('exec','-T','app','php','bin/benchmark.php','--url=http://127.0.0.1:8000',"--n=$N","--c=$Concurrency","--d=$Duration","--out=/work/docs/$tag-run$run.json") -Log "$tag-benchmark$run.txt"
        }
        $report=if($stage -eq 'starter'){'starter-benchmark'}else{'benchmark'}
        DC -Arguments @('exec','-T','app','php','bin/render-report.php',"/work/docs/$tag-run1.json","/work/docs/$tag-run2.json","/work/docs/$report.md","/work/images/$report.svg")
        DC -Arguments @('exec','-T','app','php','bin/reset-db.php') -Log "$tag-final-reset.txt"
        if($stage -eq 'starter'){DC -Arguments @('stop')}
    }
    # Report only completed checks. The benchmark renderer writes numerical results separately.
    $testDoc=Join-Path $docs 'testing.md'
    $testText=[IO.File]::ReadAllText($testDoc)
    $testText=[regex]::Replace($testText,'(?m)^\|[^\r\n]*\| Не проверено \| — \|\r?\n','')
    $testText=$testText.Replace('Для полного запуска требуется Docker с PostgreSQL и phpredis. Ниже зафиксированы ожидаемые результаты, а фактические не подменены предположениями.','Ниже приведены локальные и фактические интеграционные проверки.')
    $begin='<!-- ACTUAL_START -->'; $end='<!-- ACTUAL_END -->'
    $actual=@($begin,'','## Фактические результаты запуска Docker','','| Проверка | Ожидаемый результат | Фактический результат | Итог |','|---|---|---|---|')
    foreach($line in [IO.File]::ReadAllLines((Join-Path $docs 'own-cache-tests.txt'))){
        if($line -match '^\[(PASS|FAIL)\] (.*?) \| expected: (.*?) \| actual: (.*)$'){
            $actual+=('| '+$Matches[2].Replace('|','\|')+' | '+$Matches[3].Replace('|','\|')+' | '+$Matches[4].Replace('|','\|')+' | '+$Matches[1]+' |')
        }
    }
    foreach($tag in @('starter','own')){
        foreach($phase in @('warm','offline','recovered')){
            $file=Join-Path $docs "$tag-outage-$phase.txt"
            if(Test-Path $file){
                $line=([IO.File]::ReadAllLines($file)|Where-Object {$_ -match '^\[PASS\]'}|Select-Object -Last 1)
                $expected=if($phase -eq 'warm'){'HTTP 200, HIT'}elseif($phase -eq 'offline'){'HTTP 200, BYPASS, updated data'}else{'HTTP 200, MISS/HIT, updated data'}
                if($line){$actual+=('| '+$tag+' '+$phase+' | '+$expected+' | '+$line.Replace('|','\|')+' | PASS |')}
            }
        }
    }
    foreach($tag in @('starter','own')){
        $f=Join-Path $docs "$tag-redis.txt"
        if(Test-Path $f){ $line=([IO.File]::ReadAllLines($f)|Where-Object {$_ -match 'PONG'}|Select-Object -Last 1); if($line){$actual+=('| '+$tag+' Redis | PONG | '+$line.Replace('|','\|')+' | PASS |')} }
        $f=Join-Path $docs "$tag-api-tests.txt"
        if(Test-Path $f){ $line=([IO.File]::ReadAllLines($f)|Where-Object {$_ -match '^(Total|Passed|Failed|Итого):'}) -join '; '; if($line){$actual+=('| '+$tag+' API tests | Все проверки PASS | '+$line.Replace('|','\|')+' | PASS |')} }
    }
    $actual+=@('','Автотесты: [своя система](own-api-tests.txt); [кеш](own-cache-tests.txt). Для заготовки см. отдельный лог starter-api-tests.txt, если выполнен полный прогон.','',$end)
    $actualText=$actual -join "`n"
    if($testText.Contains($begin)){$testText=[regex]::Replace($testText,'(?s)<!-- ACTUAL_START -->.*?<!-- ACTUAL_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m) $actualText})}else{$testText+="`n`n"+$actualText}
    [IO.File]::WriteAllText($testDoc,$testText,$utf8)
    $readmePath=Join-Path $root 'README.md'
    $readme=[IO.File]::ReadAllText($readmePath)
    $apiSummary=([IO.File]::ReadAllLines((Join-Path $docs 'own-api-tests.txt'))|Where-Object {$_ -match '^(Total|Passed|Failed):'}) -join '; '
    $cacheSummary=([IO.File]::ReadAllLines((Join-Path $docs 'own-cache-tests.txt'))|Where-Object {$_ -match '^(Total|Passed|Failed):'}) -join '; '
    $validation="<!-- VALIDATION_START -->`n`nФактические результаты: API — $apiSummary; кеш — $cacheSummary. Проверка остановки и восстановления Redis завершилась успешно. Результаты и журналы: [таблица проверок](docs/testing.md), [API](docs/own-api-tests.txt), [кеш](docs/own-cache-tests.txt).`n`n<!-- VALIDATION_END -->"
    $readme=[regex]::Replace($readme,'(?s)<!-- VALIDATION_START -->.*?<!-- VALIDATION_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m) $validation})
    [IO.File]::WriteAllText($readmePath,$readme,$utf8)

    Write-Host 'ALL REQUESTED CHECKS FINISHED. See docs and images.' -ForegroundColor Green
    Write-Host 'Own application: http://127.0.0.1:8011/client/'
} finally { $env:DB_PORT=$oldDb; $env:REDIS_PORT=$oldRedis }
