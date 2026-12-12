$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$compose = @('compose','-p','isit-lab11-own','-f',(Join-Path $root 'src/docker-compose.yml'),'--profile','background')
$log = Join-Path $root 'docs/docker-worker.txt'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$lines = New-Object 'System.Collections.Generic.List[string]'
function Record([string]$s) { Write-Host $s; $lines.Add($s) }
function DC {
    param([string[]]$Arguments,[switch]$AllowFailure)
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { $out = @(& docker @compose @Arguments 2>&1 | ForEach-Object { $_.ToString() }); $code = $LASTEXITCODE }
    finally { $ErrorActionPreference = $old }
    if ($code -ne 0 -and !$AllowFailure) { throw "Docker command failed ($code): $($Arguments -join ' ')`n$($out -join "`n")" }
    return $out
}
function Stats { (DC -Arguments @('exec','-T','app','php','bin/queue-stats.php') | Out-String) | ConvertFrom-Json }
function RestartCount([string]$id) {
    $v = & docker inspect --format '{{.RestartCount}}' $id
    if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect worker' }
    return [int]$v
}
$oldBase = $env:LAB11_PHP_BASE; $oldDb = $env:DB_PORT; $oldRedis = $env:REDIS_PORT
$started = $false
try {
    $env:DB_PORT='5437'; $env:REDIS_PORT='6383'
    $images = @(& docker image ls --format '{{.Repository}}:{{.Tag}}')
    if ($LASTEXITCODE -ne 0) { throw 'Cannot list Docker images' }
    if ($images -contains 'isit-lab11-php-base:local') { $env:LAB11_PHP_BASE='isit-lab11-php-base:local' }
    Record ('UTC: ' + [DateTime]::UtcNow.ToString('o'))
    # Stop only the earlier isolated LAB11 check, freeing the three ports.
    $ids = @(& docker ps -q --filter 'label=com.docker.compose.project=isit-lab11-clean-check')
    if ($LASTEXITCODE -ne 0) { throw 'Docker is not available' }
    if ($ids.Count -gt 0) { & docker stop @ids | Out-Host; if ($LASTEXITCODE -ne 0) { throw 'Cannot stop old LAB11 check' } }
    DC -Arguments @('config','--quiet') | Out-Null
    DC -Arguments @('stop','worker') | Out-Host
    DC -Arguments @('up','-d','--build','--wait','app') | Out-Host
    $s=Stats
    if ($s.queued -ne 0 -or $s.processing -ne 0 -or $s.delayed -ne 0 -or $s.dead -ne 0) { throw 'Expected an empty LAB11 queue; stop other workers and inspect queue first' }
    $started=$true
    DC -Arguments @('up','-d','--build','--wait','--no-deps','--force-recreate','worker') | Out-Host
    $id = (DC -Arguments @('ps','-q','worker') | Select-Object -Last 1).Trim()
    if (!$id) { throw 'Worker container not found' }
    $policy = & docker inspect --format '{{.HostConfig.RestartPolicy.Name}}' $id
    if ($LASTEXITCODE -ne 0 -or $policy -ne 'unless-stopped') { throw 'Unexpected restart policy' }
    Record "Restart policy: $policy"
    # Docker restart policy is active after a successful start of at least 10 s.
    Start-Sleep -Seconds 11
    $before=RestartCount $id
    $job = (DC -Arguments @('exec','-T','app','php','bin/queue-demo.php','--slow') | Select-Object -Last 1).Trim()
    if ($job -notmatch '^[a-f0-9]{16}$') { throw "Invalid demo job ID: $job" }
    Record "Job: $job"
    $deadline=(Get-Date).AddSeconds(10)
    do { $s=Stats; if ($s.processing -eq 1) { break }; Start-Sleep -Milliseconds 250 } while ((Get-Date) -lt $deadline)
    if ($s.processing -ne 1) { throw 'Worker did not reserve the job' }
    Record ('Before crash: '+($s | ConvertTo-Json -Compress))
    Record "RestartCount before: $before"
    # Kill the PHP child, NOT the container: Docker must restart it itself.
    $crash=DC -Arguments @('exec','-T','worker','php','tests/worker-crash.php') -AllowFailure
    foreach($line in $crash) { Record $line }
    $deadline=(Get-Date).AddSeconds(65)
    $count=0; $after=$before; $s=$null
    do {
        Start-Sleep -Seconds 1
        $after=RestartCount $id
        $s=Stats
        $sql="SELECT count(*) FROM demo_results WHERE job_id = '$job';"
        $count=[int](DC -Arguments @('exec','-T','db','psql','-U','postgres','-d','room_booking_lab11','-Atc',$sql) | Select-Object -Last 1)
        if ($after -gt $before -and $count -eq 1 -and $s.queued -eq 0 -and $s.processing -eq 0 -and $s.delayed -eq 0 -and $s.dead -eq 0) { break }
    } while ((Get-Date) -lt $deadline)
    Record "RestartCount after: $after"
    Record "Database rows for job: $count"
    Record ('After recovery: '+($s | ConvertTo-Json -Compress))
    $workerLogs=DC -Arguments @('logs','--no-color','--no-log-prefix','worker')
    Record 'Worker log:'
    foreach($line in $workerLogs) { Record $line }
    $joined=$workerLogs -join "`n"
    if ($after -le $before -or $count -ne 1 -or $s.queued -ne 0 -or $s.processing -ne 0 -or $s.delayed -ne 0 -or $s.dead -ne 0 -or $joined -notmatch ('DONE '+$job+'\b') -or $joined -notmatch 'Возвращено в очередь: [1-9]' -or ([regex]::Matches($joined, ('START '+$job+'\b')).Count -lt 2)) { throw 'Automatic restart/recovery not confirmed' }
    Record 'PASS: automatic Docker restart, recovered job, exactly one database row, empty queue.'
} catch { Record ('FAIL: '+$_.Exception.Message); throw }
finally {
    if ($started) { try { DC -Arguments @('stop','worker') | Out-Host } catch { Record ('Worker stop error: '+$_.Exception.Message) } }
    [IO.File]::WriteAllText($log,((($lines.ToArray() | ForEach-Object { $_.TrimEnd() }) -join "`n").TrimEnd()+"`n"),$utf8)
    $env:LAB11_PHP_BASE=$oldBase; $env:DB_PORT=$oldDb; $env:REDIS_PORT=$oldRedis
}