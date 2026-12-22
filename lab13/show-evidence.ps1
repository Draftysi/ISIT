param([ValidateSet('connection','indexing','sync','fallback','comparison','results')][string]$Section='results')
$docs=Join-Path $PSScriptRoot 'docs'
function Show([string]$Name){Get-Content (Join-Path $docs $Name) -Encoding UTF8}
switch($Section){
 'connection' { Show 'search-check.txt' }
 'indexing' { Show 'load-searchdata.txt'; Show 'reindex-large.txt' }
 'sync' { Show 'search-tests.txt' | Select-String 'Воркер остановлен|Синхронизация после запуска|Отставание копии|Обновление индекса|Удаление из индекса|Идемпотентность|Перестроение'; Show 'search-recovery.txt' }
 'fallback' { Show 'search-outage.txt'; Show 'search-recovery.txt' }
 'comparison' { Show 'benchmark-large.md' | Select-String '^\| (Встреча|встречи|встеча|кварц) \|' }
 'results' { Show 'results.txt' }
}
