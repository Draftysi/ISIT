<?php
declare(strict_types=1);
namespace App\Ai;
interface AiClient {
    public function complete(string $system,string $user,array $options=[]): array;
    public function model(): string;
}
