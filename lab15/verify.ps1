param(
 [ValidateSet('Setup','All')][string]$Phase='All',
 [string]$ProjectName='isit-lab15-own',
 [int]$AppPort=8021,
 [int]$DbPort=5444,
 [int]$RedisPort=6390
)
$ErrorActionPreference='Stop'
[Console]::OutputEncoding=[Text.Encoding]::UTF8
$OutputEncoding=[Text.Encoding]::UTF8
$root=$PSScriptRoot; $docs=Join-Path $root 'docs'
if($ProjectName -notmatch '^isit-lab15-[a-z0-9-]+$'){throw 'Use an isolated LAB15 project name'}
$null=New-Item -ItemType Directory -Force $docs
$utf8=New-Object System.Text.UTF8Encoding($false)
$env:APP_PORT="$AppPort";$env:DB_PORT="$DbPort";$env:REDIS_PORT="$RedisPort"
$env:LAB15_NET_PREFIX=if($ProjectName -eq 'isit-lab15-own'){'10.214.16'}else{'10.214.17'}
$env:AI_MODE='mock';$env:AI_LIMIT='20';$env:AI_DAILY_TOKENS='20000'
$env:SEARCH_ENABLED='0';$env:CLICKHOUSE_ENABLED='0';$env:COMPOSE_PROFILES='';$env:LAB15_SKIP_SEARCH='1'
$compose=@('compose','-p',$ProjectName,'-f',(Join-Path $root 'src/docker-compose.yml'))
function Run-Compose {
 param([string[]]$Arguments,[string]$Log='')
 $previous=$ErrorActionPreference;$ErrorActionPreference='Continue'
 try{$lines=@(& docker @compose @Arguments 2>&1 | ForEach-Object {$_.ToString()});$code=$LASTEXITCODE}finally{$ErrorActionPreference=$previous}
 $lines|ForEach-Object {Write-Host $_}
 if($Log){[IO.File]::WriteAllText((Join-Path $docs $Log),(($lines -join "`n")+"`n"),$utf8)}
 if($code -ne 0){throw "Docker command failed ($code): $($Arguments -join ' ')"}
}
function PHP {
 param([string[]]$Arguments,[string]$Log='')
 Run-Compose -Arguments (@('exec','-T','app','php')+$Arguments) -Log $Log
}
$tags=@(docker image ls --format '{{.Repository}}:{{.Tag}}')
if($LASTEXITCODE -ne 0){throw 'Start Docker Desktop first.'}
if($tags -contains 'isit-lab11-php-base:local'){$env:LAB15_PHP_BASE='isit-lab11-php-base:local'}else{$env:LAB15_PHP_BASE='php:8.4-cli'}
Write-Host "LAB15 $Phase, mock only, project $ProjectName, PHP base $env:LAB15_PHP_BASE"
Run-Compose -Arguments @('--profile','background','--profile','search','--profile','analytics','stop','worker','search-worker','events-worker','opensearch','clickhouse','grafana')
Run-Compose -Arguments @('up','-d','--build','--wait','--wait-timeout','300','db','redis','app') -Log 'compose.txt'
PHP -Arguments @('-m') -Log 'php-modules.txt'
PHP -Arguments @('bin/reset-db.php','--skip-search','--skip-analytics') -Log 'reset.txt'
PHP -Arguments @('bin/ai-check.php') -Log 'ai-check.txt'
if($Phase -eq 'Setup'){Write-Host "LAB15 SETUP PASSED. http://127.0.0.1:$AppPort/client/";return}
PHP -Arguments @('bin/ai-check.php','--stub') -Log 'ai-check-stub.txt'
foreach($test in @('api-tests','cache-tests','queue-tests','events-unit','events-tests','ai-tests')){
 PHP -Arguments @('bin/reset-db.php','--skip-search','--skip-analytics')
 PHP -Arguments @("tests/$test.php") -Log "$test.txt"
}
PHP -Arguments @('bin/reset-db.php','--skip-search','--skip-analytics')
PHP -Arguments @('bin/ai-compare-prompts.php') -Log 'prompt-comparison.txt'
PHP -Arguments @('bin/reset-db.php','--skip-search','--skip-analytics')
Run-Compose -Arguments @('--profile','background','up','-d','worker')
Write-Host "LAB15 VERIFICATION PASSED. Open http://127.0.0.1:$AppPort/client/" -ForegroundColor Green
