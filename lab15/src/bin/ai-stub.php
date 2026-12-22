<?php
declare(strict_types=1);
// Локальная учебная заглушка, никакого обращения к внешнему API.
header('Content-Type: application/json');
$body=json_decode(file_get_contents('php://input'),true);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$mode=str_contains($path,'/messages')?'anthropic':'openai';
$user=($body['messages'][count($body['messages'])-1]['content']??'');
if(!is_string($user))$user='';
if(str_contains($user,'timeout')){sleep(3);}
$valid=$mode==='anthropic'?($_SERVER['HTTP_X_API_KEY']??'')==='stub-only':($_SERVER['HTTP_AUTHORIZATION']??'')==='Bearer stub-only';
if(!$valid||str_contains($user,'401')){http_response_code(401);echo '{"error":{"message":"key sk-SYNTHETIC_TEST_ONLY"}}';return;}
if(str_contains($user,'400')){http_response_code(400);echo '{"error":{"message":"bad request"}}';return;}
if(str_contains($user,'500')){http_response_code(500);echo '{"error":{"message":"temporary failure"}}';return;}
if(str_contains($user,'429')){http_response_code(429);header('Retry-After: 1');echo '{"error":{"message":"rate limit"}}';return;}
if(str_contains($user,'badjson')){echo 'not JSON';return;}
if(str_contains($user,'missing')){echo '{}';return;}
if(str_contains($user,'unstable')){
    $file=sys_get_temp_dir().'/lab15-stub-'.hash('sha256',$mode.$user);
    $n=is_file($file)?(int)file_get_contents($file):0;file_put_contents($file,(string)($n+1),LOCK_EX);
    if($n<2){http_response_code(503);echo '{"error":{"message":"temporarily unavailable"}}';return;}
    @unlink($file);
}
if($mode==='anthropic')echo json_encode(['content'=>[['type'=>'text','text'=>'Первый блок'],['type'=>'text','text'=>'Второй блок']],'usage'=>['input_tokens'=>12,'output_tokens'=>8]],JSON_UNESCAPED_UNICODE);
else echo json_encode(['choices'=>[['message'=>['content'=>'Ответ OpenAI-совместимой заглушки']]],'usage'=>['prompt_tokens'=>10,'completion_tokens'=>7]],JSON_UNESCAPED_UNICODE);
