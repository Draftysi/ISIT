<?php
declare(strict_types=1);
namespace App\Core;
final class RequestMetrics {
    public static function start(string $method,string $path):void{
        $start=hrtime(true);
        // Только шаблон пути, без пользовательского query string и тела.
        $safe=preg_match('#^/api/(?:login|logout|me|rooms|bookings|users|reports|queue|notifications|events|search|ai|debug)(?:/(?:[0-9]+|ai|summary|describe|classify|agenda|ask|status|jobs|download|stats|suggest|error|bookings))*$#D',$path)?$path:'/api/(other)';
        header_register_callback(static function()use($start){
            $ms=(hrtime(true)-$start)/1e6;
            header(sprintf('X-Response-Time: %.3f ms',$ms));
            if(config('debug'))header('X-DB-Queries: '.Database::queryCount());
        });
        register_shutdown_function(static function()use($start,$method,$safe){
            $ms=(hrtime(true)-$start)/1e6;
            if($ms>config('slow_ms'))error_log(sprintf('МЕДЛЕННЫЙ ЗАПРОС %s %s: %.3f мс; SQL=%d',$method,$safe,$ms,Database::queryCount()));
        });
    }
}
