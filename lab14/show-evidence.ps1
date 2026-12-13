param([ValidateSet('connection','export','queries','outage','benchmark','results')][string]$Section='results')
$docs=Join-Path $PSScriptRoot 'docs'
switch($Section){
 'connection' {Get-Content (Join-Path $docs 'clickhouse-check.txt') -Encoding UTF8}
 'export' {foreach($f in 'export-before.txt','export-after.txt','export-repeat.txt'){Write-Host $f;Get-Content (Join-Path $docs $f) -Encoding UTF8}}
 'queries' {Get-Content (Join-Path $docs 'analytics-results.md') -Encoding UTF8 | Select-Object -First 55}
 'outage' {foreach($f in 'clickhouse-outage.txt','clickhouse-recovery.txt'){Get-Content (Join-Path $docs $f) -Encoding UTF8}}
 'benchmark' {Get-Content (Join-Path $docs 'benchmark.txt') -Encoding UTF8 | Select-Object -First 25}
 'results' {Get-Content (Join-Path $docs 'results.txt') -Encoding UTF8}
}
