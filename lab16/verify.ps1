param(
 [ValidateSet('Light','Full')][string]$Mode='Full',
 [ValidateSet('Setup','Tests','Profile','All')][string]$Phase='All',
 [string]$ProjectName='isit-lab16-own',
 [int]$AppPort=8023,
 [int]$DbPort=5445,
 [int]$RedisPort=6391,
 [int]$SearchPort=9207,
 [int]$ClickHousePort=8127,
 [int]$GrafanaPort=3004
)
$ErrorActionPreference='Stop'
[Console]::OutputEncoding=[Text.Encoding]::UTF8
$OutputEncoding=[Text.Encoding]::UTF8
$root=$PSScriptRoot;$docs=Join-Path $root 'docs'
if($ProjectName -notmatch '^isit-lab16-[a-z0-9-]+$'){throw 'Use an isolated LAB16 project name'}
$null=New-Item -ItemType Directory -Force $docs
$utf8=New-Object System.Text.UTF8Encoding($false)
$env:APP_PORT="$AppPort";$env:DB_PORT="$DbPort";$env:REDIS_PORT="$RedisPort";$env:OPENSEARCH_PORT="$SearchPort";$env:CLICKHOUSE_PORT="$ClickHousePort";$env:GRAFANA_PORT="$GrafanaPort"
$env:LAB16_NET_PREFIX=if($ProjectName -eq 'isit-lab16-own'){'10.214.18'}else{'10.214.19'}
$env:AI_MODE='mock';$env:AI_LIMIT='20';$env:AI_DAILY_TOKENS='20000';$env:EVENT_EXPORT_MODE='outbox'
$env:SEARCH_ENABLED=if($Mode -eq 'Full'){'1'}else{'0'}
$env:CLICKHOUSE_ENABLED=$env:SEARCH_ENABLED
$env:LAB16_SKIP_SEARCH=if($Mode -eq 'Full'){'0'}else{'1'}
$env:COMPOSE_PROFILES=''
$env:SLOW_MS='20'
$compose=@('compose','-p',$ProjectName,'-f',(Join-Path $root 'src/docker-compose.yml'))
function Run-Compose {
 param([string[]]$Arguments,[string]$Log='')
 $previous=$ErrorActionPreference;$ErrorActionPreference='Continue'
 try{$lines=@(& docker @compose @Arguments 2>&1 | ForEach-Object {$_.ToString()});$code=$LASTEXITCODE}finally{$ErrorActionPreference=$previous}
 $lines|ForEach-Object {Write-Host $_}
 if($Log){$clean=@($lines|ForEach-Object {$_.TrimEnd()});[IO.File]::WriteAllText((Join-Path $docs $Log),(($clean -join "`n").TrimEnd()+"`n"),$utf8)}
 if($code -ne 0){throw "Docker command failed ($code): $($Arguments -join ' ')"}
}
function PHP {
 param([string[]]$Arguments,[string]$Log='')
 Run-Compose -Arguments (@('--profile','app','exec','-T','app','php')+$Arguments) -Log $Log
}
$tags=@(docker image ls --format '{{.Repository}}:{{.Tag}}')
if($LASTEXITCODE -ne 0){throw 'Start Docker Desktop first.'}
if($tags -contains 'isit-lab11-php-base:local'){$env:LAB16_PHP_BASE='isit-lab11-php-base:local'}else{$env:LAB16_PHP_BASE='php:8.4-cli'}
Write-Host "LAB16 $Mode / $Phase; project $ProjectName, PHP base $env:LAB16_PHP_BASE"
# Never stop or remove lab15 or earlier projects. Only stop the lab16 project's workers.
Run-Compose -Arguments @('--profile','full','--profile','app','stop','worker','search-worker','events-worker')
if($Mode -eq 'Light'){Run-Compose -Arguments @('--profile','full','stop','opensearch','clickhouse','grafana')}
$services=@('db','redis')
if($Mode -eq 'Full'){$services+=@('opensearch','clickhouse','grafana')}
$profiles=if($Mode -eq 'Full'){@('--profile','full','--profile','app')}else{@('--profile','app')}
Run-Compose -Arguments ($profiles+@('up','-d','--wait','--wait-timeout','300')+$services) -Log 'compose-services.txt'
Run-Compose -Arguments ($profiles+@('up','-d','--build','--wait','--wait-timeout','300','app')) -Log 'compose-app.txt'
PHP -Arguments @('bin/init-db.php') -Log 'init-db.txt'
$ready=$false
for($i=0;$i -lt 30;$i++){try{Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1:$AppPort/api/me" -TimeoutSec 3|Out-Null;$ready=$true;break}catch{if($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -eq 401){$ready=$true;break};Start-Sleep -Seconds 1}}
if(-not $ready){throw 'API not ready: check docker compose logs app'}
$skip=@()
if($Mode -eq 'Light'){$skip=@('--skip-search','--skip-analytics')}
# Reusable setup is nondestructive; tests/benchmark reset only isolated LAB16 data.
if($Phase -in @('Tests','All')){
 PHP -Arguments (@('tests/run-all.php')+$skip) -Log 'run-all.txt'
}
if($Phase -in @('Profile','All')){
 PHP -Arguments (@('bin/reset-db.php')+$skip)
 PHP -Arguments @('bin/load-bigdata.php') -Log 'load-bigdata.txt'
 PHP -Arguments @('bin/compare-profile.php') -Log 'profile-comparison.txt'
 PHP -Arguments @('bin/load-test.php') -Log 'load-test.txt'
}
if($Phase -ne 'Setup'){
 PHP -Arguments (@('bin/reset-db.php')+$skip)
 if($Mode -eq 'Full'){
  PHP -Arguments @('bin/seed-events.php','--count=3000')
  PHP -Arguments @('bin/seed-search-events.php')
  PHP -Arguments @('bin/export-events.php','--all','--outbox')
 }
}
$workers=@('worker');if($Mode -eq 'Full'){$workers+=@('search-worker','events-worker')}
Run-Compose -Arguments ($profiles+@('up','-d','--build')+$workers)
$smoke=@('bin/smoke.php');if($Mode -eq 'Full'){$smoke+= '--strict'}
PHP -Arguments $smoke -Log 'smoke.txt'
Write-Host "LAB16 $Mode $Phase PASSED. http://127.0.0.1:$AppPort/client/" -ForegroundColor Green
if($Mode -eq 'Full'){Write-Host "Grafana: http://127.0.0.1:$GrafanaPort/d/lab16-events"}
