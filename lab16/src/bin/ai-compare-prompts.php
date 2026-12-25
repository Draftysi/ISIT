<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Ai\{AiFeatures,AiService};
use App\Models\BookingRepository;
$svc=new AiService();$repo=new BookingRepository();
echo "Модель: ".$svc->model()."\n";
echo "ID | Краткий (симв./вход/выход/мс) | Подробный (симв./вход/выход/мс)\n";
for($id=1;$id<=5;$id++){
    $row=$repo->find($id);if(!$row)continue;
    [$s,$u]=AiFeatures::summaryPrompt($row);
    [$sd,$ud]=AiFeatures::summaryPrompt($row,true);
    $a=$svc->ask('short_experiment',1,$s,$u);
    $b=$svc->ask('detailed_experiment',1,$sd,$ud);
    echo "$id | ".mb_strlen($a['text'])."/".$a['input_tokens']."/".$a['output_tokens']."/".$a['took_ms']." | ".mb_strlen($b['text'])."/".$b['input_tokens']."/".$b['output_tokens']."/".$b['took_ms']."\n";
    echo "  кратко: ".str_replace("\n","; ",$a['text'])."\n  подробно: ".str_replace("\n","; ",$b['text'])."\n";
}
