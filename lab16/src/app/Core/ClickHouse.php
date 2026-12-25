<?php
declare(strict_types=1);
namespace App\Core;
use RuntimeException;
final class ClickHouse
{
    // 1.1: HTTP POST; транспортная ошибка и недоступность имеют код 503.
    public static function request(string $sql, array $params=[], ?string $data=null, int $timeout=10, ?string $database=null): string
    {
        $c=config('clickhouse');
        $args=['database'=>$database??$c['database'],'wait_end_of_query'=>1];
        foreach($params as $key=>$value){
            if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',(string)$key)||!is_scalar($value))throw new RuntimeException('Invalid ClickHouse parameter');
            $args['param_'.$key]=(string)$value;
        }
        if($data!==null)$args['query']=$sql;
        $ch=curl_init(rtrim($c['url'],'/').'/?'.http_build_query($args,'','&',PHP_QUERY_RFC3986));
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data??$sql,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_HTTPHEADER=>['X-ClickHouse-User: '.$c['user'],'X-ClickHouse-Key: '.$c['password'],'Content-Type: text/plain; charset=utf-8'],
            CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT=>$timeout,CURLOPT_NOSIGNAL=>true]);
        $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
        if($body===false||in_array($status,[502,503,504],true))throw new RuntimeException('ClickHouse недоступен: '.$err,503);
        if($status!==200)throw new RuntimeException('ClickHouse HTTP '.$status.': '.trim((string)$body),$status);
        return (string)$body;
    }
    // 1.2: значения передаются отдельно, строки JSON разбираются независимо.
    public static function query(string $sql,array $params=[],int $timeout=10): array
    {
        $body=trim(self::request(rtrim(trim($sql),';')." FORMAT JSONEachRow",$params,null,$timeout));
        if($body==='')return [];
        return array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),preg_split('/\r?\n/',$body));
    }
    // 2.2: одна вставка на пачку, не по HTTP-запросу на каждое событие.
    public static function insert(array $rows,string $table='events'): void
    {
        if(!$rows)return;
        if(!in_array($table,['events','events_probe'],true))throw new RuntimeException('Invalid table');
        $body=implode("\n",array_map(fn($row)=>json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),$rows))."\n";
        self::request("INSERT INTO $table FORMAT JSONEachRow",[],$body,30);
    }
    public static function init(bool $recreate=false): void
    {
        self::request('CREATE DATABASE IF NOT EXISTS analytics',[],null,10,'default');
        if($recreate){foreach(['events_daily_mv','events_daily','events','events_big_daily_mv','events_big_daily','events_big','events_probe'] as $name)self::request('DROP TABLE IF EXISTS '.$name);}
        foreach(explode(';',file_get_contents(BASE_PATH.'/sql/clickhouse-schema.sql')) as $sql)if(trim($sql)!=='')self::request(trim($sql));
        self::request("CREATE USER IF NOT EXISTS grafana_reader IDENTIFIED WITH sha256_password BY 'reader_secret'");
        self::request('GRANT SELECT ON analytics.* TO grafana_reader');
        self::request('GRANT SELECT ON system.* TO grafana_reader');
    }
}
