<?php
declare(strict_types=1);
namespace App\Core;
final class MeteredPDO extends \PDO {
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):\PDOStatement|false {
        Database::countQuery();
        return parent::query($query,$fetchMode,...$fetchModeArgs);
    }
    public function exec(string $statement):int|false {
        Database::countQuery();
        return parent::exec($statement);
    }
}
