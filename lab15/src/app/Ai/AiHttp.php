<?php
declare(strict_types=1);
namespace App\Ai;
final class AiHttp {
    public static function post(string $url,array $headers,array $body,int $timeout=20): array {
        $responseHeaders=[];
        $ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>min(5,$timeout),CURLOPT_TIMEOUT=>$timeout,CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json','Accept: application/json'],$headers),CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$responseHeaders){if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$responseHeaders[strtolower(trim($k))]=trim($v);}return strlen($line);}]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if($raw===false||$status===0)throw new AiException('AI-сервис недоступен или истёк таймаут',502,true);
        return [$status,$responseHeaders,$raw];
    }
    public static function decode(int $status,array $headers,string $raw): array {
        if($status<200||$status>=300){
            $headers=array_change_key_case($headers,CASE_LOWER);
            $after=$headers['retry-after']??'0';$delay=ctype_digit((string)$after)?(int)$after:max(0,(int)strtotime((string)$after)-time());
            $retry=$status===429||$status>=500;
            // Не доверяем произвольному сообщению внешнего сервиса: в нём может быть ключ.
            $message=match($status){401,403=>'AI-сервис не настроен',429=>'AI-сервис ограничил частоту запросов',default=>'AI-сервис: HTTP '.$status};
            throw new AiException($message,$status,$retry,$delay);
        }
        try{$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new AiException('Неожиданный формат ответа AI',502);}
        if(!is_array($data))throw new AiException('Неожиданный формат ответа AI',502);
        return $data;
    }
    public static function result(mixed $text,mixed $input,mixed $output): array {
        if(!is_string($text)||trim($text)===''||!is_int($input)||!is_int($output)||$input<0||$output<0)throw new AiException('Неожиданный формат ответа AI',502);
        return ['text'=>AiGuard::redact($text),'input_tokens'=>$input,'output_tokens'=>$output];
    }
}
