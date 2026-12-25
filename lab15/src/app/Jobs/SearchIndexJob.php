<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\{Queue,Search,Events};
final class SearchIndexJob
{
    public static function enqueue(array $payload): void
    {
        if (getenv('SEARCH_ENABLED') === '0') { header('X-Search-Index-Status: disabled'); return; }
        $old=Queue::selected();Queue::select('search');
        try {
            $job=['id'=>bin2hex(random_bytes(8)),'type'=>'search_index','payload'=>$payload+['actor_id'=>(int)AUTH_USER['id']],'attempts'=>0,'created_at'=>gmdate(DATE_ATOM),'request_id'=>Events::requestId()];
            Queue::push($job); header('X-Search-Index-Status: queued');
        } catch(\Throwable $e) { error_log('Search indexing enqueue: '.get_class($e)); header('X-Search-Index-Status: unavailable'); }
        finally { Queue::select($old); }
    }
    public static function handle(array $payload,string $jobId,int $attempts): void
    {
        if (isset($payload['booking_id'])) {
            $id=(int)$payload['booking_id'];$doc=Search::document($id);
            if($doc!==null)Search::indexDocument($doc);else Search::deleteDocument($id);
        } elseif(isset($payload['room_id'])) {
            $after=0;while($docs=Search::documents($after,500,(int)$payload['room_id'])){Search::bulk(Search::alias(),$docs,true);$after=(int)end($docs)['id'];} Search::refresh();
        } else throw new \RuntimeException('Unknown search indexing payload');
    }
}
