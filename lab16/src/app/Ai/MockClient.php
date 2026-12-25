<?php
declare(strict_types=1);
namespace App\Ai;
final class MockClient implements AiClient {
    public function model():string{return 'mock-room-booking-v1';}
    private function field(string $s,string $key,string $fallback='не указано'):string {
        return preg_match('/^'.preg_quote($key,'/').':\s*(.+)$/mu',$s,$m)?trim($m[1]):$fallback;
    }
    private function data(string $s):string{return trim(str_replace(['<task_data>','</task_data>'],'',$s));}
    public function complete(string $system,string $user,array $options=[]):array {
        if(str_contains($user,'[[mock:fail]]'))throw new AiException('Учебный сбой AI-сервиса',503,true);
        $data=$this->data($user);
        if(str_contains($user,'[[mock:badjson]]'))$text='Не JSON';
        elseif(str_contains($system,'CLASSIFY')){
            $urgent=str_contains(mb_strtolower($data),'сроч');
            $text=json_encode(['priority'=>$urgent?'high':'medium','tags'=>['переговоры','бронирование'],'reason'=>$urgent?'В теме указан признак срочности.':'В теме нет явного признака срочности.'],JSON_UNESCAPED_UNICODE);
        }elseif(str_contains($system,'AGENDA')){
            $topic=$this->field($data,'Тема','встречи');
            $text=json_encode(['items'=>['Согласовать цель: '.$topic,'Обсудить вопросы участников','Записать решения и следующие шаги']],JSON_UNESCAPED_UNICODE);
        }elseif(str_contains($system,'DESCRIBE')){
            $text='Предлагаемый план встречи: '.$this->field($data,'Название').'. Уточнить повестку и участников, согласовать ожидаемый результат.';
        }elseif(str_contains($system,'ASK')){
            $parts=explode("\n---\n",$data);$items=[];
            foreach($parts as $part)if(preg_match('/ИД бронирования: (\[#\d+\])/u',$part,$m))$items[]=$m[1].' '.$this->field($part,'Тема').' — '.$this->field($part,'Дата').', '.$this->field($part,'Время').', статус: '.$this->field($part,'Статус').'.';
            $text=$items?'По найденным бронированиям: '.implode(' ',$items):'В найденных бронированиях ответа нет. Уточните вопрос.';
        }elseif(str_contains($system,'ROOM_SUMMARY')){
            $parts=explode("\n---\n",$data);$items=[];
            foreach($parts as $part)if(preg_match('/ИД бронирования: (\[#\d+\])/u',$part,$m))$items[]=$m[1].' '.$this->field($part,'Тема').' ('.$this->field($part,'Дата').', '.$this->field($part,'Статус').')';
            $text='Сводка расписания. В доступной выборке встреч: '.count($items).'. '.($items?implode('; ',$items).'.':'Бронирований нет.');
        }else{
            $name=$this->field($data,'Тема','Проверочный запрос');
            $text='Резюме: «'.$name.'» запланировано на '.$this->field($data,'Дата').' с '.$this->field($data,'Время').'. Статус: '.$this->field($data,'Статус').'.';
            if(str_contains($system,'DETAILED'))$text.=' Комната №'.$this->field($data,'Зал').', участников: '.$this->field($data,'Участников').'. Перед встречей следует проверить актуальность расписания.';
        }
        // Учебная модель использует оценку, а не реальные токены внешнего провайдера.
        return AiHttp::result($text,(int)ceil(mb_strlen($system.$user)/4),(int)ceil(mb_strlen($text)/4));
    }
}
