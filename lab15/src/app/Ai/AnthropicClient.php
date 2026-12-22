<?php
declare(strict_types=1);
namespace App\Ai;
final class AnthropicClient implements AiClient {
    public function __construct(private string $url,private string $key,private string $name,private int $timeout=20){}
    public function model():string{return $this->name;}
    public function complete(string $system,string $user,array $options=[]):array {
        if(!$this->key||!$this->name)throw new AiException('AI-сервис не настроен',401);
        [$code,$headers,$raw]=AiHttp::post(rtrim($this->url,'/').'/messages',['x-api-key: '.$this->key,'anthropic-version: 2023-06-01'],['model'=>$this->name,'system'=>$system,'messages'=>[['role'=>'user','content'=>$user]],'max_tokens'=>$options['max_tokens']??500,'temperature'=>0.2],$this->timeout);
        return self::parse($code,$headers,$raw);
    }
    public static function parse(int $code,array $headers,string $raw):array {
        $data=AiHttp::decode($code,$headers,$raw);$parts=[];
        foreach($data['content']??[] as $block){if(($block['type']??'')==='text'&&is_string($block['text']??null))$parts[]=$block['text'];}
        return AiHttp::result(implode("\n",$parts),$data['usage']['input_tokens']??null,$data['usage']['output_tokens']??null);
    }
}
