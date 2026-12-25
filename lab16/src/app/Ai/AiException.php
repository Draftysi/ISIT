<?php
declare(strict_types=1);
namespace App\Ai;
final class AiException extends \RuntimeException {
    public function __construct(string $message, int $code=502, public readonly bool $retryable=false, public readonly int $retryAfter=0) {
        parent::__construct($message,$code);
    }
}
