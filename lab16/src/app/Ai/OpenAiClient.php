<?php
declare(strict_types=1);
namespace App\Ai;
final class OpenAiClient implements AiClient {
    public function __construct(private string $url,private string $key,private string $name,private int $timeout=20){}
    public function model():string{return $this->name;}
    public function complete(string $system,string $user,array $options=[]):array {
        if(!$this->name)throw new AiException('AI-сервис не настроен',401);
        $headers=$this->key!==''?['Authorization: Bearer '.$this->key]:[];
        [$code,$headers,$raw]=AiHttp::post(rtrim($this->url,'/').'/chat/completions',$headers,['model'=>$this->name,'messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$user]],'max_tokens'=>$options['max_tokens']??500,'temperature'=>0.2],$this->timeout);
        return self::parse($code,$headers,$raw);
    }
    public static function parse(int $code,array $headers,string $raw):array {
        $d=AiHttp::decode($code,$headers,$raw);
        return AiHttp::result($d['choices'][0]['message']['content']??null,$d['usage']['prompt_tokens']??null,$d['usage']['completion_tokens']??null);
    }
}
