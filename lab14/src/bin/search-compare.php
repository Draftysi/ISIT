<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\{Search,Database};
try {
    $mode=$argv[1]??'small';if(!in_array($mode,['small','large'],true))throw new RuntimeException('Mode small or large');
    $count=(int)Database::getConnection()->query('SELECT count(*) FROM bookings')->fetchColumn();
    $index=Search::request('GET','/'.Search::alias().'/_count');if($index['status']!==200||(int)$index['body']['count']!==$count)throw new RuntimeException('Index and database count mismatch');
    $cases=[['Встреча','Точная подстрока в теме'],['встречи','Другая словоформа'],['встеча','Опечатка'],['продаж встреча','Обратный порядок слов'],['101','Номер комнаты'],['панорамный','Расположение комнаты'],['совещание','Синоним к слову «собрание»'],['кварц','Редкое слово (100 из новых 100000)'],['абракадабра','Отсутствующее слово']];
    $rows=[];
    foreach($cases as [$q,$purpose]){
        foreach(['ILIKE','PG FTS','OpenSearch'] as $engine){
            $run=fn()=>match($engine){'ILIKE'=>Search::postgres($q),'PG FTS'=>Search::postgres($q,fts:true),'OpenSearch'=>Search::search($q,timeout:15)};
            $run();$times=[];$last=null;for($i=0;$i<5;$i++){$t=hrtime(true);$last=$run();$times[]=(hrtime(true)-$t)/1e6;}
            $rows[]=['query'=>$q,'purpose'=>$purpose,'engine'=>$engine,'count'=>$last['total'],'top_ids'=>array_slice(array_column($last['results'],'id'),0,5),'times_ms'=>array_map(fn($v)=>round($v,3),$times),'mean_ms'=>round(array_sum($times)/count($times),3)];
        }
    }
    $md="# Сравнение поиска ($mode)\n\nUTC: ".gmdate(DATE_ATOM).". Бронирований в PostgreSQL и документов в OpenSearch: $count. Один прогрев и пять замеров каждого запроса, последовательное выполнение. Время PHP-клиента включает получение точного количества, страницы до 10 строк и группировок; для OpenSearch — ещё HTTP/JSON и подсветку. ILIKE и PG FTS ищут только тему, OpenSearch также номер и расположение комнаты. Результаты разных механизмов не обязаны совпадать. Для измерения используется таймаут до 15 с, чтобы измерить медленный запрос, а не заменить его fallback (API сохраняет 1 с).\n\n| Запрос | Назначение | Способ | Найдено | Первые ID | Замеры, мс | Среднее, мс |\n|---|---|---|---:|---|---|---:|\n";
    foreach($rows as $r)$md.='| '.$r['query'].' | '.$r['purpose'].' | '.$r['engine'].' | '.$r['count'].' | '.implode(', ',$r['top_ids']).' | '.implode(', ',$r['times_ms']).' | '.$r['mean_ms']." |\n";
    $md.="\n## Анализ\n\n";
    foreach($cases as [$q,$purpose]){$a=array_values(array_filter($rows,fn($r)=>$r['query']===$q));$fast=$a;usort($fast,fn($x,$y)=>$x['mean_ms']<=>$y['mean_ms']);$reason=match($q){
        'Встреча'=>'Проверка точного совпадения; ILIKE находит буквальную подстроку, морфология и нечёткий поиск могут расширить выдачу.',
        'встречи'=>'Окончание изменено: ILIKE не нормализует формы, оба полнотекстовых механизма приводят слова к основе.',
        'встеча'=>'Опечатка: нечёткий поиск допускает редактирование термов, ILIKE и PG FTS этого не делают.',
        'продаж встреча'=>'ILIKE требует соседства слов в заданном порядке; PG FTS требует оба слова, OpenSearch ищет независимо от порядка и допускает OR.',
        '101'=>'Число присутствует в номере комнаты или в теме; OpenSearch дополнительно индексирует номер переговорной.',
        'панорамный'=>'Проверка совпадений в теме и в расположении комнаты; только OpenSearch индексирует расположение.',
        'совещание'=>'В поле title.syn добавлены предметные синонимы, поэтому OpenSearch может находить также собрания.',
        'кварц'=>'Редкий термин: GIN и инвертированный индекс могут сократить число прочитанных записей; точное количество и группировки тоже влияют на время.',
        default=>'Проверка отрицательного запроса; возможные нечёткие совпадения оцениваются отдельно.',
        };$md.='- «'.$q.'»: ILIKE — '.$a[0]['count'].', PG FTS — '.$a[1]['count'].', OpenSearch — '.$a[2]['count'].'; минимальное среднее время у '.$fast[0]['engine'].' ('.$fast[0]['mean_ms']." мс). $reason\n";}
    $md.="\nILIKE ищет буквальную подстроку и не выполняет морфологию, PG FTS нормализует формы слов, но не исправляет опечатки и здесь ограничен темой. OpenSearch использует взвешенные поля, BM25, нечёткий поиск и синонимы. Избыточные совпадения возможны: нечёткий поиск не является семантическим. Для оценки качества важны контрольные ID из автотестов, а не только число совпадений. При небольшой базе сетевой вызов может стоить дороже SQL; на большой базе результат зависит от частоты слова, группировок, индексов и кэша. Время не является универсальным обещанием производительности.\n";
    file_put_contents('/work/docs/benchmark-'.$mode.'.md',$md);file_put_contents('/work/docs/benchmark-'.$mode.'.json',json_encode(['rows'=>$count,'measurements'=>$rows],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo $md;echo 'Search comparison: PASS'.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
