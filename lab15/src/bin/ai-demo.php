<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Ai\{AiGuard,AiFeatures,AiService};
use App\Models\BookingRepository;
$op=$argv[1]??'summary';$id=(int)($argv[2]??2);
if($op==='redact'){echo AiGuard::redact('Почта user@example.com, Bearer abc123, ключ sk-test-demo, телефон +7 (999) 123-45-67').PHP_EOL;exit;}
if($op==='describe')$p=AiFeatures::describePrompt($argv[2]??'Планирование переговоров');
else{
    $row=(new BookingRepository())->find($id);if(!$row)throw new RuntimeException('Booking not found');
    $p=match($op){'summary'=>AiFeatures::summaryPrompt($row),'detailed'=>AiFeatures::summaryPrompt($row,true),'classify'=>AiFeatures::classifyPrompt($row),'agenda'=>AiFeatures::agendaPrompt($row),default=>throw new RuntimeException('Unknown command')};
}
echo "SYSTEM:\n".$p[0]."\nUSER:\n".$p[1].PHP_EOL;
$validate=match($op){'classify'=>[AiFeatures::class,'parseClassification'],'agenda'=>[AiFeatures::class,'parseAgenda'],default=>null};
$r=(new AiService())->ask($op,1,$p[0],$p[1],$validate);
echo json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
