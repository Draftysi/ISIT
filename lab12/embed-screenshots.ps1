$ErrorActionPreference='Stop'
$path=Join-Path $PSScriptRoot 'README.md'
$text=[IO.File]::ReadAllText($path)
$entries=@(
    @{File='client.png'; Caption='Рисунок 1 — Работа клиентской части после авторизации'},
    @{File='events-check.png'; Caption='Рисунок 2 — Запись события, очистка секретов и поиск по X-Request-Id'},
    @{File='events-journal.png'; Caption='Рисунок 3 — Журнал событий: вход, изменение бронирования, воркер, ошибки 500 и 503'},
    @{File='analytics.png'; Caption='Рисунок 4 — Результаты SQL-аналитики и контроль расчётов'},
    @{File='results.png'; Caption='Рисунок 5 — Итоги автотестов и сравнение индексов'}
)
$lines=@('<!-- SCREENSHOTS_START -->','')
foreach($e in $entries) {
    if(Test-Path (Join-Path $PSScriptRoot ('images/'+$e.File))) {
        $lines += '**'+$e.Caption+'**'; $lines += ''; $lines += '!['+$e.Caption+'](images/'+$e.File+')'; $lines += ''
    }
}
if($lines.Count -eq 2) { $lines += '[Инструкция по скриншотам](docs/screenshots.md)'; $lines += '' }
$lines += '<!-- SCREENSHOTS_END -->'
$section=$lines -join "`n"
$text=[regex]::Replace($text,'(?s)<!-- SCREENSHOTS_START -->.*?<!-- SCREENSHOTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m) $section})
[IO.File]::WriteAllText($path,$text,(New-Object System.Text.UTF8Encoding($false)))
