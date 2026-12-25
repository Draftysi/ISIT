<?php
declare(strict_types=1);
namespace App\Core;
use PDO;
final class Database {
    private static ?PDO $connection=null;
    private static int $queries=0;
    public static function countQuery():void{self::$queries++;}
    public static function queryCount():int{return self::$queries;}
    public static function getConnection():PDO {
        if(self::$connection===null){
            $db=config('db');
            $dsn="pgsql:host={$db['host']};port={$db['port']};dbname={$db['dbname']};connect_timeout=3";
            try{
                self::$connection=new MeteredPDO($dsn,$db['user'],$db['password'],[
                    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STATEMENT_CLASS=>[MeteredStatement::class,[]],
                ]);
            }catch(\PDOException $e){throw new \RuntimeException('База данных недоступна',503,$e);}
        }
        return self::$connection;
    }
}
