<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Ai\{AiService,AiFeatures,AiException};
use App\Models\{BookingRepository,RoomRepository,AiJobRepository};
use App\Jobs\Jobs;
final class AiApiController {
    private function uid():int{return (int)AUTH_USER['id'];}
    private function admin():bool{return AUTH_USER['role']==='admin';}
    private function id(string $id):int{if(!ctype_digit($id)||(int)$id<1||(int)$id>2147483647)json_error('Некорректный ID',400);return (int)$id;}
    private function booking(string $id):array{
        $r=(new BookingRepository())->find($this->id($id));if(!$r)json_error('Бронирование не найдено',404);
        if(!$this->admin()&&(int)$r['user_id']!==$this->uid())json_error('Недостаточно прав',403);
        return $r;
    }
    private function input(string $key,int $max):string{
        $body=json_input();$t=$body[$key]??null;
        if(!is_string($t)||!mb_check_encoding($t,'UTF-8')||mb_strlen($t=trim($t))<3||mb_strlen($t)>$max)json_error('Введите '.$key.' (3–'.$max.' символов)',422);
        return $t;
    }
    private function output(string $fn,array $prompt,?callable $validate=null,array $extra=[]):never{
        try{$r=(new AiService())->ask($fn,$this->uid(),$prompt[0],$prompt[1],$validate);$fields=match($fn){'summary'=>['summary'=>$r['text']],'describe'=>['description'=>$r['text']],'classify','agenda'=>$r['value'],'ask'=>['answer'=>$r['text']],default=>[]};
            if($fn==='ask'&&isset($extra['sources'])){
                preg_match_all('/\[#(\d+)\]/',$r['text'],$matches);
                foreach($extra['sources'] as &$source)$source['cited']=in_array((string)$source['id'],$matches[1],true);unset($source);
            }
            json_response($extra+$fields+$r);}
        catch(AiException $e){
            if($e->retryAfter>0)header('Retry-After: '.$e->retryAfter);
            json_error(match($e->getCode()){429=>$e->getMessage(),401,403=>'AI-сервис не настроен',default=>'AI-сервис не смог обработать запрос. Попробуйте позже.'},$e->getCode()===429?429:502);
        }
    }
    public function status():void{if(!$this->admin())json_error('Недостаточно прав',403);$c=config('ai');$s=new AiService();json_response(['mode'=>$c['mode'],'adapter'=>$c['mode'],'model'=>$s->model(),'rate_limit'=>$c['limit'],'cache_ttl'=>$c['cache_ttl'],'has_key'=>match($c['mode']){'anthropic'=>$c['anthropic_key']!=='','openai'=>$c['openai_key']!=='',default=>false}]);}
    public function summary(string $id):void{$this->output('summary',AiFeatures::summaryPrompt($this->booking($id),($_GET['detail']??'')==='detailed'));}
    public function describe():void{$this->output('describe',AiFeatures::describePrompt($this->input('title',200)));}
    public function classify(string $id):void{$this->output('classify',AiFeatures::classifyPrompt($this->booking($id)),[AiFeatures::class,'parseClassification']);}
    public function agenda(string $id):void{$this->output('agenda',AiFeatures::agendaPrompt($this->booking($id)),[AiFeatures::class,'parseAgenda']);}
    public function ask():void{
        $q=$this->input('question',300);$rows=AiFeatures::retrieve($q,$this->uid(),$this->admin());
        $sources=array_map(fn($r)=>['id'=>(int)$r['id'],'subject'=>\App\Ai\AiGuard::redact($r['subject'])],$rows);
        $this->output('ask',AiFeatures::askPrompt($q,$rows),null,['sources'=>$sources]);
    }
    public function createRoomSummary(string $id):void{
        $room=$this->id($id);if(!(new RoomRepository())->find($room))json_error('Комната не найдена',404);
        $repo=new AiJobRepository();$job=$repo->create($this->uid(),$room);
        if(Jobs::dispatch('ai_summary',['ai_job_id'=>$job,'actor_id'=>$this->uid()])===null){$repo->finish($job,null,'Очередь недоступна');json_error('Очередь недоступна',503);}
        header('Location: /api/ai/jobs/'.$job);json_response($repo->find($job),202);
    }
    public function job(string $id):void{
        $r=(new AiJobRepository())->find($this->id($id));if(!$r)json_error('Запрос не найден',404);
        if(!$this->admin()&&(int)$r['user_id']!==$this->uid())json_error('Недостаточно прав',403);
        json_response($r);
    }
}
