$ErrorActionPreference='Stop'
$root=$PSScriptRoot
$utf8=New-Object System.Text.UTF8Encoding($false)
$items=@(
    @('queries-extra.png','Динамика активности за 14 дней'),
    @('connection.png','Связь с ClickHouse, структура таблицы и пакетная вставка'),
    @('export.png','Выгрузка событий из PostgreSQL и повторный запуск'),
    @('queries.png','Результаты аналитических запросов'),
    @('grafana.png','Информационная панель Grafana: обзор'),
    @('grafana-extra.png','Дополнительные панели и последние события'),
    @('alert.png','Правило предупреждения Grafana'),
    @('outage.png','Недоступность ClickHouse и восстановление'),
    @('benchmark.png','Сравнение скорости PostgreSQL и ClickHouse'),
    @('results.png','Итоги автоматизированной проверки')
)
$section="<!-- SCREENSHOTS_START -->`n`n";$report="# Скриншоты`n`n";$count=0
foreach($item in $items){
    $f=$item[0];$title=$item[1]
    if(Test-Path (Join-Path $root "images/$f")){
        $section+="### $title`n`n![$title](images/$f)`n`n";$report+="- [$title](../images/$f)`n";$count++
    }
}
$section+='<!-- SCREENSHOTS_END -->'
$p=Join-Path $root 'README.md';$s=[IO.File]::ReadAllText($p)
$s=[regex]::Replace($s,'(?s)<!-- SCREENSHOTS_START -->.*?<!-- SCREENSHOTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m)$section})
[IO.File]::WriteAllText($p,$s,$utf8)
[IO.File]::WriteAllText((Join-Path $root 'docs/screenshots.md'),$report,$utf8)
Write-Host "Embedded screenshots: $count"
