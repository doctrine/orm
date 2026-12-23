<?php

declare(strict_types=1);

namespace Doctrine\ORM\Query;

use Doctrine\ORM\Query\Exec\PreparedExecutorFinalizer;
use Doctrine\ORM\Query\Exec\SingleSelectSqlFinalizer;
use Doctrine\ORM\Query\Exec\SqlFinalizer;
use LogicException;

class SqlOutputWalker extends SqlWalker implements OutputWalker
{
    public function getFinalizer(AST\DeleteStatement|AST\UpdateStatement|AST\SelectStatement $AST): SqlFinalizer
    {
        return match (true) {
            $AST instanceof AST\SelectStatement => new SingleSelectSqlFinalizer($this->createSqlForFinalizer($AST)),
            $AST instanceof AST\UpdateStatement => new PreparedExecutorFinalizer($this->createUpdateStatementExecutor($AST)),
            $AST instanceof AST\DeleteStatement => new PreparedExecutorFinalizer($this->createDeleteStatementExecutor($AST)),
            default => throw new LogicException('Unexpected AST node type'),
        };
    }
}
