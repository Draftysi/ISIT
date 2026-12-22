<?php
declare(strict_types=1);
namespace App\Ai;
final class AiGuard {
    public static function redact(string $s): string {
        foreach (['anthropic_key','openai_key'] as $name) {
            $key=config('ai')[$name]??'';
            if ($key!=='') $s=str_replace($key,'[ключ]',$s);
        }
        $patterns=[
          '/\bBearer\s+[^\s,;"<>]+/iu'=>'Bearer [скрыто]',
          '/\bsk-[a-zA-Z0-9_-]+/u'=>'[ключ]',
          '/[a-zA-Z0-9.!#$%&\x27*+\/=?^_\x60{|}~-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/u'=>'[email]',
          '/(?<!\w)(?:\+\d(?:[ ().-]*\d){9,14}|8(?:[ ().-]*\d){10}|\d{10,15})(?!\w)/u'=>'[phone]',
          '/\b[a-f0-9]{32,}\b/iu'=>'[токен]',
          '/((?:password|passwd|secret|api[_ -]?key|token|пароль|токен)\s*[:=]\s*)[^\s,;"<>]+/iu'=>'$1[secret]',
        ];
        foreach($patterns as $p=>$replacement) $s=preg_replace($p,$replacement,$s)??'';
        return $s;
    }
    public static function clip(string $s,int $max=2000):string {
        $s=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',' ',$s)??'';
        return mb_strlen($s)>$max?mb_substr($s,0,$max).'…':$s;
    }
    public static function data(string $tag,array $fields):string {
        if(!preg_match('/^[a-z_]+$/D',$tag))throw new \InvalidArgumentException('Invalid tag');
        $lines=[];foreach($fields as $k=>$v)$lines[]=$k.': '.self::safe((string)$v,2000);
        return '<'.$tag.">\n".implode("\n",$lines)."\n</".$tag.'>';
    }
    public static function safe(string $s,int $max=4000): string {
        return str_replace(['<','>'],['‹','›'],self::clip(self::redact($s),$max));
    }
}
