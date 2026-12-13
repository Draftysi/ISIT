<?php
declare(strict_types=1);
namespace App\Core;

use PDO;
use RuntimeException;

final class Search
{
    public static function alias(): string { return config('search')['alias']; }
    public static function request(string $method,string $path,array|string|null $body=null,int $timeout=5): array
    {
        $ch=curl_init(rtrim(config('search')['url'],'/').$path);
        $headers=['Accept: application/json'];
        if ($body!==null) $headers[]='Content-Type: '.(is_string($body)?'application/x-ndjson':'application/json');
        curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT_MS=>$timeout*1000,CURLOPT_HTTPHEADER=>$headers]);
        if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,is_string($body)?$body:self::json($body));
        $raw=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
        if ($raw===false || $code===0 || $code===503) throw new RuntimeException('OpenSearch unavailable',503);
        $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('Invalid OpenSearch response');
        return ['status'=>$code,'body'=>$data];
    }
    private static function json(mixed $v): string { return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
    private static function ok(array $r): array {
        if ($r['status']<200 || $r['status']>=300) throw new RuntimeException('OpenSearch HTTP '.$r['status'].': '.substr(self::json($r['body']['error']??'unknown'),0,500));
        return $r['body'];
    }
    public static function ping(): array { return self::ok(self::request('GET','/',null,1)); }
    public static function mapping(): array
    {
        $text=['type'=>'text','analyzer'=>'russian','search_analyzer'=>'russian'];
        // Дополнительное подполе с предметными синонимами. Базовый русский анализатор сохраняется.
        $title=$text+['fields'=>['syn'=>['type'=>'text','analyzer'=>'room_syn','search_analyzer'=>'room_syn']]];
        return ['settings'=>['number_of_shards'=>1,'number_of_replicas'=>0,'analysis'=>[
            'filter'=>['room_synonyms'=>['type'=>'synonym','synonyms'=>['совещание, собрание','переговорная, переговорка']], 'ru_stop'=>['type'=>'stop','stopwords'=>'_russian_'],'ru_stem'=>['type'=>'stemmer','language'=>'russian']],
            'analyzer'=>['room_syn'=>['type'=>'custom','tokenizer'=>'standard','filter'=>['lowercase','room_synonyms','ru_stop','ru_stem']]]]],
            'mappings'=>['dynamic'=>'strict','properties'=>['id'=>['type'=>'integer'],'title'=>$title,'room_title'=>$text,'description'=>$text,'status'=>['type'=>'keyword'],'room_id'=>['type'=>'integer'],'starts_at'=>['type'=>'date'],'ends_at'=>['type'=>'date'],'participants'=>['type'=>'integer']]]];
    }
    private const SOURCE_SQL = "SELECT b.id,b.subject AS title,b.room_id,('Переговорная ' || r.room_number) AS room_title, r.location AS description,b.status,to_char(b.starts_at,'YYYY-MM-DD\"T\"HH24:MI:SS') AS starts_at,to_char(b.ends_at,'YYYY-MM-DD\"T\"HH24:MI:SS') AS ends_at,b.participants FROM bookings b JOIN rooms r ON r.id=b.room_id";
    private static function normalize(array $row): array {
        foreach (['id','room_id','participants'] as $k) $row[$k]=(int)$row[$k];
        return $row;
    }
    public static function documents(int $after=0,int $limit=500,?int $room=null): array
    {
        $sql=self::SOURCE_SQL.' WHERE b.id > :after'; $params=['after'=>$after];
        if ($room!==null) { $sql.=' AND b.room_id=:room'; $params['room']=$room; }
        $s=Database::getConnection()->prepare($sql.' ORDER BY b.id LIMIT '.max(1,min(1000,$limit))); $s->execute($params);
        return array_map([self::class,'normalize'],$s->fetchAll());
    }
    public static function document(int $id): ?array {
        $s=Database::getConnection()->prepare(self::SOURCE_SQL.' WHERE b.id=:id'); $s->execute(['id'=>$id]); $row=$s->fetch(); return $row?self::normalize($row):null;
    }
    public static function bulk(string $index,array $docs,bool $aliasOnly=false): int
    {
        if (!$docs) return 0;
        $lines=[]; foreach ($docs as $doc) { $lines[]=self::json(['index'=>['_index'=>$index,'_id'=>(string)$doc['id']]]); $lines[]=self::json($doc); }
        $r=self::ok(self::request('POST','/_bulk'.($aliasOnly?'?require_alias=true':''),implode("\n",$lines)."\n",60));
        if (($r['errors']??true) || count($r['items']??[])!==count($docs)) throw new RuntimeException('Bulk contains failed or missing items');
        return count($docs);
    }
    public static function refresh(): void { self::ok(self::request('POST','/'.self::alias().'/_refresh',null,30)); }
    public static function indexDocument(array $doc): void { self::ok(self::request('PUT','/'.self::alias().'/_doc/'.$doc['id'].'?refresh=wait_for&require_alias=true',$doc,10)); }
    public static function deleteDocument(int $id): void {
        $r=self::request('DELETE','/'.self::alias().'/_doc/'.$id.'?refresh=wait_for',null,10);
        if ($r['status']===404 && ($r['body']['result']??null)==='not_found') return;
        self::ok($r);
    }
    public static function reindexAll(bool $acquireLock=true): array
    {
        $oldQueue=Queue::selected(); Queue::select('search'); $lock=null;
        $db=Database::getConnection(); $index=self::alias().'_v'.gmdate('YmdHis').'_'.bin2hex(random_bytes(3)); $created=false; $switchStarted=false;
        $start=hrtime(true);
        try {
            if ($acquireLock) $lock=Queue::lock();
            $old=self::request('GET','/_alias/'.self::alias());
            $oldIndices=$old['status']===404?[]:array_keys(self::ok($old));
            self::ok(self::request('PUT','/'.$index,self::mapping(),30)); $created=true;
            $db->beginTransaction(); $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $count=0;$after=0;
            while ($docs=self::documents($after)) { $count+=self::bulk($index,$docs); $after=(int)end($docs)['id']; }
            $db->commit();
            self::ok(self::request('POST','/'.$index.'/_refresh',null,30));
            $actual=(int)self::ok(self::request('GET','/'.$index.'/_count'))['count'];
            if ($actual!==$count) throw new RuntimeException('Index count mismatch');
            $actions=[];foreach($oldIndices as $oldIndex) $actions[]=['remove'=>['index'=>$oldIndex,'alias'=>self::alias()]];
            $actions[]=['add'=>['index'=>$index,'alias'=>self::alias()]];
            $switchStarted=true;
            $swapped=self::ok(self::request('POST','/_aliases',['actions'=>$actions],30));
            if (!($swapped['acknowledged']??false)) throw new RuntimeException('Alias switch not acknowledged');
            foreach($oldIndices as $oldIndex) if (str_starts_with($oldIndex,self::alias().'_v')) self::ok(self::request('DELETE','/'.$oldIndex,null,30));
            $seconds=(hrtime(true)-$start)/1e9;
            return ['index'=>$index,'count'=>$count,'seconds'=>round($seconds,3),'documents_per_second'=>round($count/max($seconds,0.001),2)];
        } catch (\Throwable $e) {
            if($db->inTransaction())$db->rollBack();
            if($created&&!$switchStarted) try {self::request('DELETE','/'.$index);}catch(\Throwable){}
            throw $e;
        } finally { if(is_resource($lock))fclose($lock);Queue::select($oldQueue); }
    }
    public static function query(string $q,string $status='',?int $room=null,int $limit=10,int $offset=0,bool $suggest=false): array
    {
        $filter=[];if($status!=='')$filter[]=['term'=>['status'=>$status]];if($room!==null)$filter[]=['term'=>['room_id'=>$room]];
        $match=$suggest?['match_phrase_prefix'=>['title'=>['query'=>$q,'max_expansions'=>30]]]:['multi_match'=>['query'=>$q,'fields'=>['title^3','room_title^2','description','title.syn^2'],'fuzziness'=>'AUTO','operator'=>'or']];
        return ['from'=>$offset,'size'=>$limit,'track_total_hits'=>true,'query'=>['bool'=>['must'=>[$match],'filter'=>$filter]],'sort'=>[['_score'=>'desc'],['id'=>'asc']],
            'highlight'=>['encoder'=>'html','pre_tags'=>['<mark>'],'post_tags'=>['</mark>'],'fields'=>['title'=>(object)[],'title.syn'=>(object)[],'room_title'=>(object)[],'description'=>(object)[]]],
            'aggs'=>['statuses'=>['terms'=>['field'=>'status','size'=>10]],'rooms'=>['terms'=>['field'=>'room_id','size'=>100]]]];
    }
    public static function search(string $q,string $status='',?int $room=null,int $limit=10,int $offset=0,bool $suggest=false,int $timeout=1): array
    {
        $body=self::query($q,$status,$room,$limit,$offset,$suggest);
        // Unified highlighter поддерживает нечёткие совпадения; отдельное поле синонимов тоже подсвечивается.
        $r=self::ok(self::request('POST','/'.self::alias().'/_search',$body,$timeout));
        if (($r['timed_out']??false)||($r['_shards']['failed']??0)>0) throw new RuntimeException('Incomplete search results');
        $results=[];foreach($r['hits']['hits'] as $hit) {
            $h=$hit['highlight']??[]; if(!isset($h['title'])&&isset($h['title.syn']))$h['title']=$h['title.syn']; unset($h['title.syn']);
            $results[]=$hit['_source']+['score'=>$hit['_score'],'highlight'=>(object)$h];
        }
        return ['total'=>(int)$r['hits']['total']['value'],'results'=>$results,'aggregations'=>['statuses'=>$r['aggregations']['statuses']['buckets']??[],'rooms'=>$r['aggregations']['rooms']['buckets']??[]]];
    }
    public static function postgres(string $q,string $status='',?int $room=null,int $limit=10,int $offset=0,bool $fts=false,bool $prefix=false,bool $aggregations=true): array
    {
        $db=Database::getConnection();$p=['q'=>$fts?$q:($prefix?'':'%').strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%'];
        $where=$fts?"to_tsvector('russian',b.subject) @@ plainto_tsquery('russian',:q)":"b.subject ILIKE :q ESCAPE '!'";
        if($status!==''){$where.=' AND b.status=:status';$p['status']=$status;}
        if($room!==null){$where.=' AND b.room_id=:room';$p['room']=$room;}
        $db->beginTransaction();
        try {
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $s=$db->prepare('SELECT count(*) FROM bookings b WHERE '.$where);$s->execute($p);$total=(int)$s->fetchColumn();
            $order=$fts?"ts_rank(to_tsvector('russian',b.subject),plainto_tsquery('russian',:rank_q)) DESC,b.id ASC":'b.id ASC';
            $pageParams=$p;if($fts)$pageParams['rank_q']=$q;
            $s=$db->prepare(self::SOURCE_SQL.' WHERE '.$where.' ORDER BY '.$order.' LIMIT '.(int)$limit.' OFFSET '.(int)$offset);$s->execute($pageParams);
            $rows=array_map(fn($row)=>self::normalize($row)+['score'=>null,'highlight'=>(object)[]],$s->fetchAll());
            $groups=['statuses'=>[],'rooms'=>[]];
            if($aggregations)foreach(['statuses'=>'status','rooms'=>'room_id'] as $key=>$field){$s=$db->prepare("SELECT b.$field AS key,count(*) AS doc_count FROM bookings b WHERE $where GROUP BY b.$field ORDER BY count(*) DESC,b.$field LIMIT 100");$s->execute($p);$groups[$key]=$s->fetchAll();}
            $db->commit();return ['total'=>$total,'results'=>$rows,'aggregations'=>$groups];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
