<?php

declare(strict_types=1);

namespace Doctrine\ORM\Tools\Pagination;

use Doctrine\ORM\Query\AST;
use Doctrine\ORM\Query\Exec\FinalizedSelectExecutor;
use Doctrine\ORM\Query\Exec\PreparedExecutorFinalizer;
use Doctrine\ORM\Query\Exec\SqlFinalizer;
use Doctrine\ORM\Query\SqlOutputWalker;
use RuntimeException;

/**
 * Determines whether a query joins a collection, that is whether one root
 * entity can span several rows of the SQL result, and returns "1" or "0" in
 * place of a real SQL statement.
 *
 * {@see OffsetPaginator} uses it to decide between the two strategies of
 * {@see PaginatorQuery::getResultForOffset()} when its ``fetchJoinCollection``
 * argument is null. Like {@see RootTypeWalker}, it returns its answer through
 * the SQL string so that the result is cached in the query cache together
 * with the DQL.
 *
 * The answer is "1" when the top-level query, subqueries excluded, joins a
 * to-many association (selected or not: a non-fetched collection join also
 * repeats the root rows), joins an entity by its class instead of an
 * association, or selects from more than one root entity. Otherwise, every
 * join is a to-one association and every SQL row holds a distinct root
 * entity, so the answer is "0".
 */
final class CollectionJoinWalker extends SqlOutputWalker
{
    public function walkSelectStatement(AST\SelectStatement $selectStatement): string
    {
        $rootEntities = 0;

        foreach ($this->getQueryComponents() as $queryComponent) {
            if ($queryComponent['nestingLevel'] !== 0 || ! isset($queryComponent['metadata'])) {
                continue;
            }

            $relation = $queryComponent['relation'] ?? null;

            if ($relation === null) {
                // A root entity of the FROM clause, or a "JOIN Entity alias WITH ..." join.
                if (++$rootEntities > 1) {
                    return '1';
                }

                continue;
            }

            if ($relation->isToMany()) {
                return '1';
            }
        }

        return '0';
    }

    public function getFinalizer(AST\DeleteStatement|AST\UpdateStatement|AST\SelectStatement $AST): SqlFinalizer
    {
        if (! $AST instanceof AST\SelectStatement) {
            throw new RuntimeException(self::class . ' is to be used on SelectStatements only');
        }

        return new PreparedExecutorFinalizer(new FinalizedSelectExecutor($this->walkSelectStatement($AST)));
    }
}
