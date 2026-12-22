param([ValidateSet('check','demo','filter','analytics','results')][string]$View='results')
$ErrorActionPreference='Stop'
$docs=Join-Path $PSScriptRoot 'docs'
Clear-Host
switch($View) {
 'check' { Get-Content (Join-Path $docs 'events-check.txt') -Encoding UTF8 }
 'demo' { $text=[IO.File]::ReadAllText((Join-Path $docs 'events-demo.txt')); $blocks=$text -split '(?:\r?\n){2}'; $blocks | Where-Object { $_ -match '"type":"(login|booking_updated|server_error)"' } | Select-Object -First 4 }
 'filter' { Get-Content (Join-Path $docs 'events-demo.txt') -Encoding UTF8 | Select-String '^GET /api/events' -Context 0,1 }
 'analytics' { $a=Get-Content (Join-Path $docs 'analytics.json') -Raw -Encoding UTF8 | ConvertFrom-Json; Write-Host "Total: $($a.total); Synthetic: $($a.synthetic)"; Write-Host 'Types:'; $a.queries[1] | Format-Table -AutoSize; Write-Host 'Categories:'; $a.queries[4] | Format-Table -AutoSize; Write-Host 'Peak hours:'; $a.queries[5] | Select-Object -First 5 | Format-Table -AutoSize }
 'results' { Get-Content (Join-Path $docs 'results.txt') -Encoding UTF8 }
}
