$ErrorActionPreference='Stop'
$root=$PSScriptRoot
$path=Join-Path $root 'README.md'
$utf8=New-Object System.Text.UTF8Encoding($false)
$items=@(
    @('search-console.png','Демонстрация полнотекстового поиска через консоль'),
    @('connection.png','Проверка связи с OpenSearch, mapping и русский анализатор'),
    @('indexing.png','Массовая индексация и переключение псевдонима'),
    @('search-api.png','Ответ API: морфология, оценка и подсветка'),
    @('client.png','Полнотекстовый поиск, подсветка и группировка в клиенте'),
    @('fallback.png','Резервный поиск PostgreSQL при отключении OpenSearch'),
    @('sync.png','Отставание индекса и восстановление после запуска воркера'),
    @('comparison.png','Сравнение OpenSearch, ILIKE и PostgreSQL FTS'),
    @('results.png','Итоги автоматизированных проверок')
)
$section="<!-- SCREENSHOTS_START -->`n`n"
$doc="# Скриншоты экспериментов`n`n"
$i=0
foreach($item in $items){
    $name=$item[0];$title=$item[1]
    if(Test-Path (Join-Path $root "images/$name")){
        $i++;$caption="Рисунок $i — $title"
        $section+="**$caption**`n`n![$caption](images/$name)`n`n"
        $doc+="- [$caption](../images/$name)`n"
    }
}
$section+='<!-- SCREENSHOTS_END -->'
if($i -eq 0){$doc+="Изображения ещё не сохранены. Добавляются только фактические скриншоты после запуска.`n"}
[IO.File]::WriteAllText((Join-Path $root 'docs/screenshots.md'),$doc,$utf8)
$text=[IO.File]::ReadAllText($path)
$text=[regex]::Replace($text,'(?s)<!-- SCREENSHOTS_START -->.*?<!-- SCREENSHOTS_END -->',[System.Text.RegularExpressions.MatchEvaluator]{param($m)$section})
[IO.File]::WriteAllText($path,$text,$utf8)
Write-Host "Embedded screenshots: $i"
