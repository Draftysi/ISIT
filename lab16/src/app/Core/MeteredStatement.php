<?php
declare(strict_types=1);
namespace App\Core;
final class MeteredStatement extends \PDOStatement {
    protected function __construct(){}
    public function execute(?array $params=null):bool {
        Database::countQuery();
        return parent::execute($params);
    }
}
