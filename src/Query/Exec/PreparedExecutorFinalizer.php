<?php

declare(strict_types=1);

namespace Doctrine\ORM\Query\Exec;

use Doctrine\ORM\Query;

/**
 * PreparedExecutorFinalizer is a wrapper for the SQL finalization
 * phase that does nothing - it is constructed with the sql executor
 * already.
 */
final class PreparedExecutorFinalizer implements SqlFinalizer
{
    public function __construct(
        private AbstractSqlExecutor $executor,
    ) {
    }

    public function createExecutor(Query $query): AbstractSqlExecutor
    {
        return $this->executor;
    }
}
